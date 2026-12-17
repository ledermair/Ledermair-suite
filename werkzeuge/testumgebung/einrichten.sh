#!/bin/bash
# Richtet die lokale Testumgebung für Claude ein (WordPress + MariaDB + alle Suite-Plugins).
# Nur für die Entwicklung in einer Claude-Sitzung – nicht auf dem Testserver oder live verwenden.
# Aufruf aus dem Repository-Ordner:  bash werkzeuge/testumgebung/einrichten.sh
# Danach: WordPress unter http://localhost:8080 (admin / admin12345), Testskripte in tests/.
# Hinweis: In einer frischen Umgebung noch nicht erprobt – bei Fehlern Schritt für Schritt nachziehen.
set -e
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
WP=/home/claude/wp
HIER="$REPO/werkzeuge/testumgebung"

# 1. Pakete (falls nicht vorhanden)
command -v mysqld >/dev/null || { apt-get update -qq && DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mariadb-server; }
php -m | grep -qi mysqli || { apt-get update -qq && DEBIAN_FRONTEND=noninteractive apt-get install -y -qq php-mysql php-gd php-curl php-xml php-mbstring php-zip; }
npm ls -g playwright >/dev/null 2>&1 || echo "Hinweis: Playwright global nicht gefunden (normalerweise vorinstalliert)."

# 2. Datenbank starten und anlegen
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mysqladmin -uroot status >/dev/null 2>&1 || { (mysqld_safe > /tmp/mysqld.log 2>&1 &); for i in $(seq 1 15); do sleep 1; mysqladmin -uroot status >/dev/null 2>&1 && break; done; }
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS wp CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS 'wp'@'localhost' IDENTIFIED BY 'wp'; GRANT ALL ON wp.* TO 'wp'@'localhost'; FLUSH PRIVILEGES;"

# 3. WordPress herunterladen
mkdir -p "$WP"
if [ ! -f "$WP/site/wp-load.php" ]; then
  cd /tmp && curl -sSL https://wordpress.org/latest.tar.gz -o wp.tgz && tar xzf wp.tgz && rm -rf "$WP/site" && mv wordpress "$WP/site"
fi
cd "$WP/site"
if [ ! -f wp-config.php ]; then
  sed -e "s/database_name_here/wp/; s/username_here/wp/; s/password_here/wp/" wp-config-sample.php > wp-config.php
  sed -i "s#/\* That's all, stop editing! \*/#define( 'WP_DEBUG', true );\ndefine( 'WP_DEBUG_LOG', true );\ndefine( 'WP_DEBUG_DISPLAY', false );\ndefine( 'CONCATENATE_SCRIPTS', false );\ndefine( 'LDM_PAYPAL_TESTSERVER', 'http://127.0.0.1:8099' ); // nur Test: PayPal-Attrappe tests/pp-mock.js\n/* That's all, stop editing! */#" wp-config.php
fi

# 4. Hilfsdateien, Test-Erweiterungen (E-Mails nach /tmp/mails, PayPal- und HTTP-Attrappen)
cp "$HIER/cli.php" "$HIER/install.php" "$WP/"
cp "$HIER/start.sh" /home/claude/start.sh
mkdir -p wp-content/mu-plugins && cp "$HIER"/mu-plugins/*.php wp-content/mu-plugins/
mkdir -p /home/claude/tests && cp "$REPO"/tests/* /home/claude/tests/
cd /home/claude/tests && [ -d node_modules ] || true

# 5. Server starten, WordPress installieren, Plugins verlinken und aktivieren
bash /home/claude/start.sh
php -r 'require "/home/claude/wp/site/wp-load.php"; exit(is_blog_installed()?0:1);' 2>/dev/null || php "$WP/install.php"
for d in "$REPO"/ledermair-*/; do ln -sfn "${d%/}" "$WP/site/wp-content/plugins/$(basename "$d")"; done
cat > /tmp/aktivieren.php <<'EOF'
<?php
update_option('permalink_structure', '');
$liste = ['ledermair-suite-core/ledermair-suite-core.php'];
foreach (glob(WP_PLUGIN_DIR . '/ledermair-*/ledermair-*.php') as $f) { $p = plugin_basename($f); if (!in_array($p, $liste, true)) $liste[] = $p; }
foreach ($liste as $p) { $r = activate_plugin($p); echo $p, ': ', is_wp_error($r) ? $r->get_error_message() : 'aktiv', "\n"; }
EOF
php "$WP/cli.php" /tmp/aktivieren.php
echo "Fertig: http://localhost:8080 (admin / admin12345). Testdaten (Busse, Reisen, Touren) bitte im Test selbst anlegen."
