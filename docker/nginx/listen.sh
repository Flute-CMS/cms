#!/bin/sh
# What nginx listens on besides IPv4 :80, written at container start. [::] only where the kernel has IPv6: a host
# booted with ipv6.disable=1 has no such socket family and nginx would not start. HTTPS on :443 once a Let's
# Encrypt certificate the site's user can read is in /etc/letsencrypt (docker/scripts/ssl-issue.sh); the
# certificate is picked by the name the browser asks for and read again when certbot renews it, so a renewal
# needs no reload.
conf=/etc/nginx/flute-listen.d/listen.conf
ipv6=
[ -e /proc/net/if_inet6 ] && ipv6=1

{
    [ -n "$ipv6" ] && echo 'listen [::]:80 default_server;'

    for key in /etc/letsencrypt/live/*/privkey.pem; do
        [ -r "$key" ] || continue
        echo 'listen 443 ssl default_server;'
        [ -n "$ipv6" ] && echo 'listen [::]:443 ssl default_server;'
        cat <<'TLS'
http2 on;
ssl_certificate /etc/letsencrypt/live/$flute_tls_name/fullchain.pem;
ssl_certificate_key /etc/letsencrypt/live/$flute_tls_name/privkey.pem;
ssl_certificate_cache max=16 valid=1h;
ssl_protocols TLSv1.2 TLSv1.3;
ssl_session_cache shared:flute_tls:10m;
TLS
        echo "flute-listen: HTTPS on :443 with the certificates in /etc/letsencrypt/live" >&2
        break
    done
} > "$conf"
