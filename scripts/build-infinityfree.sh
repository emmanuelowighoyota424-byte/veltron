#!/usr/bin/env bash
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT}/dist/infinityfree"

rm -rf "${BUILD_DIR}"
mkdir -p "${BUILD_DIR}/assets" "${BUILD_DIR}/app"

# InfinityFree serves htdocs as the document root. Keep PHP application code
# alongside the front controller, and deny direct HTTP access to private paths.
cp -R "${ROOT}/app/." "${BUILD_DIR}/app/"
cp -R "${ROOT}/public/assets/." "${BUILD_DIR}/assets/"
sed 's/dirname(__DIR__)/__DIR__/g' "${ROOT}/public/index.php" > "${BUILD_DIR}/index.php"

cat > "${BUILD_DIR}/.htaccess" <<'HTACCESS'
Options -Indexes
DirectoryIndex index.php

<IfModule mod_headers.c>
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set X-Frame-Options "DENY"
  Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
</IfModule>

<IfModule mod_rewrite.c>
  RewriteEngine On
  # Explicitly send the bare domain homepage to the PHP front controller.
  RewriteRule ^$ index.php [L]
  RewriteRule ^\.well-known/ - [L]
  RewriteRule ^(app|database|bin|docs|tests|scripts|storage|dist)(/|$) - [F,L,NC]
  RewriteRule (^|/)\. - [F,L]
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteRule ^ index.php [QSA,L]
</IfModule>

<FilesMatch "(^\.env|\.(sql|md|log|ini|bak|old|sh|ya?ml|lock)$)">
  Require all denied
</FilesMatch>
HTACCESS

# Do not package secrets, local state, migrations, tests or development tooling.
test -f "${BUILD_DIR}/index.php"
test -f "${BUILD_DIR}/app/Support/Env.php"
test -f "${BUILD_DIR}/assets/css/app.css"
test -f "${BUILD_DIR}/.htaccess"
if find "${BUILD_DIR}" -type f \( -name '.env' -o -name '*.sql' -o -name '*.log' \) | grep -q .; then
  echo "Private or development files found in deployment package." >&2
  exit 1
fi

echo "InfinityFree package created at dist/infinityfree"
find "${BUILD_DIR}" -maxdepth 2 -type f | sort
