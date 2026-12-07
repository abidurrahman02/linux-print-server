#!/usr/bin/env bash
# Set up a centralized CUPS + Samba print server on Ubuntu / Debian.
# Run as root:  sudo bash setup/install_print_server.sh
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "Please run as root (sudo)." >&2
  exit 1
fi

echo "==> Installing CUPS, Samba and a virtual PDF printer"
apt-get update
apt-get install -y cups cups-client cups-bsd printer-driver-cups-pdf samba apache2 php libapache2-mod-php

echo "==> Configuring CUPS for network sharing and remote administration"
cp -n /etc/cups/cupsd.conf /etc/cups/cupsd.conf.bak || true
cupsctl --share-printers --remote-admin --remote-any
# Let the current admin user manage printers
if [[ -n "${SUDO_USER:-}" ]]; then
  usermod -aG lpadmin "$SUDO_USER"
fi

echo "==> Adding a virtual PDF printer for testing (prints to ~/PDF)"
lpadmin -p PDF_Virtual -E -v cups-pdf:/ -m lsb/usr/cups-pdf/CUPS-PDF_opt.ppd \
  -D "CUPS-PDF virtual printer" 2>/dev/null \
  || lpadmin -p PDF_Virtual -E -v cups-pdf:/ -m everywhere -D "CUPS-PDF virtual printer" || true
lpadmin -d PDF_Virtual || true

echo "==> Sharing CUPS printers with Windows clients through Samba"
cp -n /etc/samba/smb.conf /etc/samba/smb.conf.bak || true
if ! grep -q "Managed by linux-print-server" /etc/samba/smb.conf; then
  cat "$(dirname "$0")/smb-printers.conf" >> /etc/samba/smb.conf
fi
mkdir -p /var/spool/samba && chmod 1777 /var/spool/samba
testparm -s >/dev/null

echo "==> Opening firewall ports (IPP 631, SMB 445, web 80)"
if command -v ufw >/dev/null; then
  ufw allow 631/tcp
  ufw allow 445/tcp
  ufw allow 80/tcp
fi

echo "==> Installing the web dashboard into /var/www/html/print"
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p /var/www/html/print
cp -r "$APP_DIR"/{*.php,api,assets,includes,data} /var/www/html/print/
chown -R www-data:www-data /var/www/html/print/data
# Apache runs as www-data; lpadmin membership lets the admin enable/disable printers and cancel jobs
usermod -aG lpadmin www-data
sed -i "s/'backend'        => getenv('PRINT_BACKEND') ?: 'auto'/'backend'        => getenv('PRINT_BACKEND') ?: 'cups'/" /var/www/html/print/config.php

systemctl enable --now cups smbd apache2
systemctl restart cups smbd apache2

echo
echo "Done. Next steps:"
echo "  * Add your physical printers at http://$(hostname -I | awk '{print $1}'):631/admin"
echo "  * Linux clients:   lpadmin -p Lab -E -v ipp://<server-ip>/printers/<name> -m everywhere"
echo "  * Windows clients: open \\\\<server-ip> in File Explorer and double-click a printer"
echo "  * Dashboard:       http://<server-ip>/print  (change ADMIN password in /var/www/html/print/config.php)"
