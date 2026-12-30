#!/bin/sh
set -eu

if [ -f /etc/secrets/gitea-domains.json ]; then
    install -o www-data -g www-data -m 0400 /etc/secrets/gitea-domains.json /var/www/html/storage/app/private/gitea-domains.json
fi

exec apache2-foreground "$@"
