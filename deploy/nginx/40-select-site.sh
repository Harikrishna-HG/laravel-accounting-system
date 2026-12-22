#!/bin/sh
# Run by the nginx image's entrypoint before nginx starts. Serves HTTPS when a
# certificate is mounted at /etc/nginx/certs, plain HTTP otherwise.
set -eu

certs=/etc/nginx/certs
sites=/etc/nginx/sites-available
target=/etc/nginx/conf.d

rm -f "$target"/*.conf

if [ -f "$certs/server.crt" ] && [ -f "$certs/server.key" ]; then
    cp "$sites/https.conf" "$sites/redirect.conf" "$target/"
    echo "$0: certificate found, serving HTTPS on 443 and redirecting 80"
else
    cp "$sites/http.conf" "$target/"
    echo "$0: no certificate in $certs, serving plain HTTP on 80"
fi
