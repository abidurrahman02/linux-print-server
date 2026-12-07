<?php
/**
 * Talks to CUPS through its standard command-line tools (lpstat, lp, cancel,
 * cupsenable/cupsdisable).
 *
 * Two backends share one interface:
 *   CupsBackend  - a real CUPS server
 *   DemoBackend  - simulated printers saved in a JSON file, so the dashboard
 *                  can be developed and demonstrated on any computer (Windows too)
 */

class PrintError extends RuntimeException
{
}

interface PrintBackend
{
    public function name(): string;
    /** @return array<int, array{name:string,state:string,is_default:bool,description:string}> */
    public function printers(): array;
    /** @return array<int, array{job_id:string,printer:string,user:string,size:int,submitted:string,title:string,status:string}> */
    public function jobs(bool $includeCompleted = true): array;
    public function submit(string $printer, string $path, string $title, int $copies, string $user): string;
    public function cancel(string $jobId): void;
    public function setEnabled(string $printer, bool $enabled): void;
}

// ------------------------------------------------------------------ parsers

/** Parse `lpstat -p` (and optionally `lpstat -d`) output. */
function parse_printers(string $lpstatP, string $lpstatD = ''): array
{
    $default = preg_match('/^system default destination: (\S+)/m', $lpstatD, $m) ? $m[1] : null;
    $printers = [];
    foreach (preg_split('/\R/', $lpstatP) as $line) {
        if (preg_match('/^printer (\S+) (?:is (idle|printing)|now printing|disabled)/', $line, $m)) {
            $state = $m[2] ?? '';
            if ($state === '') {
                $state = str_contains($line, 'now printing') ? 'printing' : 'disabled';
            }
            $printers[] = ['name' => $m[1], 'state' => $state, 'is_default' => $m[1] === $default,
                           'description' => ''];
        }
    }
    return $printers;
}

/** Parse `lpstat -o` or `lpstat -W completed -o` output. */
function parse_jobs(string $lpstatO, string $status = 'pending'): array
{
    $jobs = [];
    foreach (preg_split('/\R/', $lpstatO) as $line) {
        if (preg_match('/^(\S+-\d+)\s+(\S+)\s+(\d+)\s+(.+?)\s*$/', $line, $m)) {
            $jobs[] = [
                'job_id' => $m[1], 'printer' => substr($m[1], 0, strrpos($m[1], '-')),
                'user' => $m[2], 'size' => (int) $m[3], 'submitted' => $m[4],
                'title' => '', 'status' => $status,
            ];
        }
    }
    return $jobs;
}

// ------------------------------------------------------------------ real CUPS

class CupsBackend implements PrintBackend
{
    public function name(): string
    {
        return 'cups';
    }

    /** Run a command safely: every argument is escaped, so user input can't inject shell code. */
    private function run(string $command, string ...$args): string
    {
        $cmd = $command . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
        exec($cmd, $output, $exitCode);
        $text = implode("\n", $output);
        if ($exitCode !== 0) {
            throw new PrintError($text !== '' ? $text : "$command failed");
        }
        return $text;
    }

    public function printers(): array
    {
        try {
            $default = $this->run('lpstat', '-d');
        } catch (PrintError) {
            $default = '';
        }
        return parse_printers($this->run('lpstat', '-p'), $default);
    }

    public function jobs(bool $includeCompleted = true): array
    {
        $jobs = parse_jobs($this->run('lpstat', '-o'));
        foreach ($jobs as &$job) {
            $job['status'] = 'printing';
        }
        if ($includeCompleted) {
            $done = parse_jobs($this->run('lpstat', '-W', 'completed', '-o'), 'completed');
            $jobs = array_merge($jobs, array_slice($done, -20));
        }
        return $jobs;
    }

    public function submit(string $printer, string $path, string $title, int $copies, string $user): string
    {
        $out = $this->run('lp', '-d', $printer, '-n', (string) $copies, '-t', $title, '-U', $user, $path);
        return preg_match('/request id is (\S+)/', $out, $m) ? $m[1] : trim($out);
    }

    public function cancel(string $jobId): void
    {
        $this->run('cancel', $jobId);
    }

    public function setEnabled(string $printer, bool $enabled): void
    {
        $this->run($enabled ? 'cupsenable' : 'cupsdisable', $printer);
    }
}

// ------------------------------------------------------------------ demo mode

class DemoBackend implements PrintBackend
{
    public const PRINT_SECONDS = 6;

    public function __construct(private string $stateFile)
    {
    }

    public function name(): string
    {
        return 'demo';
    }

    private function fresh(): array
    {
        $printers = [];
        foreach ([
            ['Lab_Laser_01', 'HP LaserJet Pro, Lab 1', true],
            ['Lab_Laser_02', 'Canon LBP, Lab 2', false],
            ['Office_Color', 'Epson colour, Office', false],
            ['PDF_Virtual', 'CUPS-PDF virtual printer', false],
        ] as [$name, $description, $default]) {
            $printers[$name] = ['name' => $name, 'state' => 'idle', 'is_default' => $default,
                                'description' => $description];
        }
        return ['next_id' => 1, 'printers' => $printers, 'jobs' => []];
    }

    /** Load state, let $change modify it, save it - all under a file lock. */
    private function withState(callable $change)
    {
        if (!is_dir(dirname($this->stateFile))) {
            mkdir(dirname($this->stateFile), 0775, true);
        }
        $handle = fopen($this->stateFile, 'c+');
        flock($handle, LOCK_EX);
        $raw = stream_get_contents($handle);
        $state = $raw ? json_decode($raw, true) : $this->fresh();
        $this->tick($state);
        $result = $change($state);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($state, JSON_PRETTY_PRINT));
        flock($handle, LOCK_UN);
        fclose($handle);
        return $result;
    }

    /** Move jobs forward in time: one job prints per printer, each takes a few seconds. */
    private function tick(array &$state): void
    {
        $now = time();
        $busy = [];
        foreach ($state['jobs'] as &$job) {
            if (in_array($job['status'], ['completed', 'cancelled'], true)) {
                continue;
            }
            $printer = $state['printers'][$job['printer']] ?? null;
            if (!$printer || $printer['state'] === 'disabled' || isset($busy[$job['printer']])) {
                $job['status'] = 'pending';
                continue;
            }
            $job['started'] ??= $now;
            if ($now - $job['started'] >= self::PRINT_SECONDS) {
                $job['status'] = 'completed';
            } else {
                $job['status'] = 'printing';
                $busy[$job['printer']] = true;
            }
        }
        unset($job);
        foreach ($state['printers'] as &$printer) {
            if ($printer['state'] !== 'disabled') {
                $printer['state'] = isset($busy[$printer['name']]) ? 'printing' : 'idle';
            }
        }
    }

    public function printers(): array
    {
        return $this->withState(fn (array &$s) => array_values($s['printers']));
    }

    public function jobs(bool $includeCompleted = true): array
    {
        return $this->withState(function (array &$s) use ($includeCompleted) {
            $jobs = array_map(function ($j) {
                unset($j['started']);
                return $j;
            }, $s['jobs']);
            return $includeCompleted ? $jobs
                : array_values(array_filter($jobs, fn ($j) => in_array($j['status'], ['pending', 'printing'], true)));
        });
    }

    public function submit(string $printer, string $path, string $title, int $copies, string $user): string
    {
        $size = filesize($path) * max(1, $copies);
        return $this->withState(function (array &$s) use ($printer, $title, $user, $size) {
            if (!isset($s['printers'][$printer])) {
                throw new PrintError("The printer or class does not exist: $printer");
            }
            if ($s['printers'][$printer]['state'] === 'disabled') {
                throw new PrintError("$printer is disabled and not accepting jobs");
            }
            $jobId = $printer . '-' . $s['next_id']++;
            $s['jobs'][] = ['job_id' => $jobId, 'printer' => $printer, 'user' => $user, 'size' => $size,
                'submitted' => date('D d M Y h:i:s A'), 'title' => $title, 'status' => 'pending'];
            $this->tick($s);
            return $jobId;
        });
    }

    public function cancel(string $jobId): void
    {
        $this->withState(function (array &$s) use ($jobId) {
            foreach ($s['jobs'] as &$job) {
                if ($job['job_id'] === $jobId && in_array($job['status'], ['pending', 'printing'], true)) {
                    $job['status'] = 'cancelled';
                    return;
                }
            }
            throw new PrintError("Job $jobId not found or already finished");
        });
    }

    public function setEnabled(string $printer, bool $enabled): void
    {
        $this->withState(function (array &$s) use ($printer, $enabled) {
            if (!isset($s['printers'][$printer])) {
                throw new PrintError("Unknown printer $printer");
            }
            $s['printers'][$printer]['state'] = $enabled ? 'idle' : 'disabled';
        });
    }
}

function make_backend(array $config): PrintBackend
{
    $mode = strtolower($config['backend']);
    $hasCups = PHP_OS_FAMILY !== 'Windows' && trim((string) @shell_exec('command -v lpstat 2>/dev/null')) !== '';
    if ($mode === 'cups' || ($mode === 'auto' && $hasCups)) {
        return new CupsBackend();
    }
    return new DemoBackend($config['demo_state']);
}
