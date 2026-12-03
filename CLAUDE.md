# CLAUDE.md

@AGENTS.md

Rules live in nested `AGENTS.md` files — read the nearest one to the file you are touching. The root `AGENTS.md` above carries the repository map, commands, the core-knows-nothing-about-modules invariant and the working style; it links the rest.


Dev server: `php flute serve` (or `composer dev`) on `127.0.0.1:8088`. Uses FrankenPHP when found — `FRANKENPHP_BINARY`, `tools/frankenphp/`, or PATH — otherwise PHP's built-in server. No committed webserver config. Under FrankenPHP it brings its own opcache limits (`storage/app/serve-ini/`, 1024 MB): on the stock 128 MB opcache fills within a few pages, FrankenPHP then reboots every PHP thread and a request still running after 6 s is killed (a streamed AI answer dies mid-way). A server started before this change keeps the old limit until it is restarted.

Never run `git commit` or `git push` without explicit approval in the current conversation. Push approval is required every time.
