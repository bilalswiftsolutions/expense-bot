# Expense Bot

A WhatsApp expense tracker. A user sends what they spent in their own words, an AI model turns the message into structured data, and the app saves it, totals it and replies with formatted summaries and charts.

```
coffee 15, lunch 40, taxi 25        →   ✅ Saved 3 expenses ... Today: 80.00 SAR
how much did I spend this week?     →   📊 This week ... + chart image
undo                                →   ↩️ Removed 3 expenses
```

## Documentation

| Document | What it covers |
|---|---|
| [docs/SETUP.md](docs/SETUP.md) | Running the project, daily commands, connecting WhatsApp |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | How a message flows through the code, and why it is built this way |
| [docs/AI_GUIDE.md](docs/AI_GUIDE.md) | AI basics and every step of how the Laravel AI SDK is used here |
| [docs/PROGRESS.md](docs/PROGRESS.md) | What is done, what is next, and the change log |

## Quick start

Requires Docker Desktop and [Ollama](https://ollama.com) with the model pulled (`ollama pull qwen2.5:7b`). PHP does not need to be installed on your machine.

```bash
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose up -d
docker compose run --rm app php artisan migrate
```

Then talk to the bot from the terminal:

```bash
docker compose run --rm app php artisan bot:simulate "coffee 15, lunch 40, taxi 25"
docker compose run --rm app php artisan bot:simulate "summary"
```

## Stack

Laravel 13 · Laravel AI SDK · Ollama (local model, switchable to a hosted one in `.env`) · PostgreSQL · Redis queues · QuickChart · WhatsApp Cloud API · Pest · Pint · Larastan · Laravel Boost
