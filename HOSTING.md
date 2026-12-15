# Hosting

Git import, step by step: [docs/DEPLOY.md](docs/DEPLOY.md)

| Host | Works | How |
|---|---|---|
| **Wasmer** | yes (live: https://backendatraynuc.wasmer.app) | Import from GitHub; Laravel is auto-detected. Add a MySQL DB + secrets |
| **Railway** | yes | Deploy from GitHub repo; uses the `Dockerfile`, listens on `$PORT`. Add MySQL + variables |
| **Render / Fly** | yes | Docker web service from the repo (same `Dockerfile`) |
| **Vercel** | no | Laravel needs a PHP server + database; put the API on Wasmer/Railway and only the Next.js site on Vercel |
