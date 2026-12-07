<?php
/**
 * Tests for the lpstat parsers and the demo backend.
 *
 *   php tests/run_tests.php
 */

require_once __DIR__ . '/../includes/cups.php';

$passed = 0;
$failed = 0;

function check(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        $passed++;
        echo "  ✓ $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ $name\n      " . $e->getMessage() . "\n";
    }
}

function assert_true($condition, string $message = 'Assertion failed'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

const LPSTAT_P = <<<TXT
printer Lab_Laser is idle.  enabled since Mon 15 Dec 2025 10:02:11 AM
printer Office_Color now printing Office_Color-7.  enabled since Mon 15 Dec 2025 10:05:00 AM
printer Old_Printer disabled since Sun 14 Dec 2025 09:00:00 PM -
	Paused
printer PDF is printing.  enabled since Mon 15 Dec 2025 10:06:00 AM
TXT;

const LPSTAT_O = <<<TXT
Lab_Laser-12            abidur         20480   Mon 15 Dec 2025 10:10:01 AM
Office_Color-7          tasnim        512000   Mon 15 Dec 2025 10:11:44 AM
TXT;

echo "Print server tests\n";

check('parses printer states and the default printer', function () {
    $printers = array_column(parse_printers(LPSTAT_P, 'system default destination: Lab_Laser'), null, 'name');
    assert_true($printers['Lab_Laser']['state'] === 'idle' && $printers['Lab_Laser']['is_default']);
    assert_true($printers['Office_Color']['state'] === 'printing');
    assert_true($printers['Old_Printer']['state'] === 'disabled');
    assert_true($printers['PDF']['state'] === 'printing');
    assert_true(count($printers) === 4, 'The indented "Paused" line must be ignored');
});

check('parses the job queue', function () {
    $jobs = parse_jobs(LPSTAT_O);
    assert_true(array_column($jobs, 'job_id') === ['Lab_Laser-12', 'Office_Color-7']);
    assert_true($jobs[1]['printer'] === 'Office_Color' && $jobs[1]['user'] === 'tasnim');
    assert_true($jobs[1]['size'] === 512000);
});

$state = sys_get_temp_dir() . '/print_demo_' . getmypid() . '.json';
$demo = new DemoBackend($state);
$file = tempnam(sys_get_temp_dir(), 'doc');
file_put_contents($file, str_repeat('x', 1000));

check('demo backend starts with four printers', function () use ($demo) {
    assert_true(count($demo->printers()) === 4);
});

check('submitting a job counts copies in the size', function () use ($demo, $file) {
    $id = $demo->submit('Lab_Laser_01', $file, 'notes.txt', 3, 'abidur');
    $job = $demo->jobs()[0];
    assert_true($job['job_id'] === $id && $job['size'] === 3000 && $job['user'] === 'abidur');
    assert_true($job['status'] === 'printing', 'First job on an idle printer should start printing');
});

check('second job on the same printer waits in the queue', function () use ($demo, $file) {
    $demo->submit('Lab_Laser_01', $file, 'second.txt', 1, 'tasnim');
    $statuses = array_column($demo->jobs(), 'status');
    assert_true($statuses === ['printing', 'pending'], 'Got ' . implode(', ', $statuses));
});

check('cancelling a job, and refusing to cancel it twice', function () use ($demo) {
    $id = $demo->jobs()[1]['job_id'];
    $demo->cancel($id);
    assert_true($demo->jobs()[1]['status'] === 'cancelled');
    try {
        $demo->cancel($id);
        throw new RuntimeException('Expected an error');
    } catch (PrintError) {
        // expected
    }
});

check('disabled printers reject new jobs', function () use ($demo, $file) {
    $demo->setEnabled('Lab_Laser_02', false);
    try {
        $demo->submit('Lab_Laser_02', $file, 'x.txt', 1, 'abidur');
        throw new RuntimeException('Expected an error');
    } catch (PrintError $e) {
        assert_true(str_contains($e->getMessage(), 'disabled'));
    }
    $demo->setEnabled('Lab_Laser_02', true);
});

check('unknown printers are rejected', function () use ($demo, $file) {
    try {
        $demo->submit('No_Such_Printer', $file, 'x.txt', 1, 'abidur');
        throw new RuntimeException('Expected an error');
    } catch (PrintError $e) {
        assert_true(str_contains($e->getMessage(), 'does not exist'));
    }
});

check('CUPS commands escape user input', function () {
    // The real backend passes every argument through escapeshellarg()
    $source = file_get_contents(__DIR__ . '/../includes/cups.php');
    assert_true(str_contains($source, "array_map('escapeshellarg', \$args)"));
    assert_true(escapeshellarg('report; rm -rf /') === "'report; rm -rf /'");
});

@unlink($state);
@unlink($file);
echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
