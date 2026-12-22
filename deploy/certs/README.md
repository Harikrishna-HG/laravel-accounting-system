# TLS certificate

Put the web server's certificate and key here to switch on HTTPS:

- `server.crt`: the certificate (with any intermediate certificates appended)
- `server.key`: its private key

The web container checks for both files when it starts. Without them it serves
plain HTTP on port 80. After adding or renewing them, run `docker compose restart web`.

Everything in this folder except this file is ignored by git. Never commit a key.
See "HTTPS" in [docs/deployment.md](../../docs/deployment.md).
