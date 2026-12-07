# Linux Print Server with Web Dashboard

A centralized print server for labs and small offices, built on **Linux, CUPS and Samba**, with
a **PHP** web dashboard so non-technical users can print and track jobs from a browser.
Built for the CSE-324 Operating System Lab at Daffodil International University.

![Dashboard](docs/dashboard.png)

## Features

- **Centralized printing:** one Linux server manages all printers and queues with CUPS.
- **Cross-platform clients:** Linux and macOS print over IPP; Windows prints over SMB through Samba.
- **Web dashboard (PHP):**
  - live printer status (idle, printing, disabled) and queue, refreshed every 5 seconds
  - upload and print PDF, text, image and PostScript files, with a copies option
  - each user sees and cancels only their own jobs
  - administrators see every job, cancel any job, and enable or disable printers
- **JSON API:** `api/printers.php` and `api/jobs.php`.
- **Demo mode:** simulated printers, so the dashboard runs on any computer, including Windows/XAMPP.
- **Security:** every CUPS command argument is escaped with `escapeshellarg()`, uploads are
  checked for type and size, CSRF tokens on forms, per-user job permissions.

## Architecture

```
 Windows clients ──SMB (445)──┐
                              ▼
 Linux/macOS ──IPP (631)──► CUPS ──► physical printers / CUPS-PDF
                              ▲
 Browser ──HTTP (80)──► Apache + PHP dashboard ──(lpstat, lp, cancel, cupsenable)
```

The dashboard calls the standard CUPS command-line tools through `includes/cups.php`, so
anything CUPS can print to works with the dashboard.

## Quick start (demo mode, Windows or any OS)

With XAMPP: copy this folder to `C:\xampp\htdocs\linux-print-server` and open
http://localhost/linux-print-server. On Windows it switches to demo mode automatically.

Or with PHP's built-in server:

```bash
PRINT_BACKEND=demo php -S localhost:8000
```

Sign in with any username to print, or as `admin` / `admin123` to manage printers.

## Full server setup (Ubuntu / Debian)

1. Install and configure CUPS, Samba, a virtual PDF printer, Apache and PHP, and deploy the dashboard:
   ```bash
   sudo bash setup/install_print_server.sh
   ```
2. Add your physical printers at `http://<server-ip>:631/admin`.
3. Change the admin password in `/var/www/html/print/config.php`.
4. Open `http://<server-ip>/print`.

### Connecting clients

| Client | How to connect |
|---|---|
| Linux | `lpadmin -p Lab -E -v ipp://<server-ip>/printers/<name> -m everywhere` |
| Windows | Open `\\<server-ip>` in File Explorer and double-click a printer |
| macOS | System Settings → Printers → Add → IP → `<server-ip>`, protocol IPP |
| Browser | `http://<server-ip>/print` |

## Configuration (`config.php`)

| Setting | Default | Purpose |
|---|---|---|
| `backend` | `auto` | `cups`, `demo`, or `auto` (CUPS if `lpstat` exists) |
| `admin_password` | `admin123` | Administrator password (change it!) |
| `allowed_types` | pdf, txt, png, jpg, jpeg, ps | File types users may print |
| `max_upload_mb` | 20 | Upload size limit |

## Tests

```bash
php tests/run_tests.php
```

9 tests cover the `lpstat` output parsers, the job queue, copies, cancelling, disabled and
unknown printers, and shell-argument escaping.

## Project structure

```
index.php, print.php, jobs.php, actions.php, login.php, logout.php
api/                       JSON endpoints
includes/cups.php          CUPS command wrapper + demo backend
includes/                  Bootstrap, layout, jobs table
assets/style.css           Styles
setup/                     CUPS/Samba/Apache install script and smb.conf snippet
tests/run_tests.php        Tests
```

## Team

Developed as a team project: Abidur Rahman, Tasnim Ahmed, Fatin Israk Sakib, S.H.M Shazib and
Mostofa Al Hossain. Supervised by Nushrat Jahan Oyshi, Lecturer, Dept. of CSE, DIU.
