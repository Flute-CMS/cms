# Shared by the three locations of docker/nginx/default.conf that send a brotli copy.
access_log off;
# Already compressed: gzip on top would send bytes no browser can read.
gzip off;
expires 30d;
add_header Cache-Control "public, max-age=2592000, immutable";
add_header X-Content-Type-Options "nosniff" always;
# Not `always`: an error answered from here is not brotli.
add_header Content-Encoding br;
add_header Vary "Accept-Encoding" always;
