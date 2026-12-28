# WebGuard

[![CI](https://github.com/marcel-breuer/webguard/actions/workflows/ci.yml/badge.svg)](https://github.com/marcel-breuer/webguard/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/marcel-breuer/webguard)](https://github.com/marcel-breuer/webguard/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

WebGuard is a self-hostable monitoring platform for websites, APIs, servers, and background jobs. It checks your services from several locations, opens an incident when they fail, alerts the right people, and keeps customers informed on public status pages.

A hosted version runs at [webguard.dev](https://webguard.dev).

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/monitorings-dark.png"><img src="docs/images/monitorings-light.png" alt="Monitoring list with fleet uptime over the last 24 hours and the status, uptime, and response time of each service"></picture>

| Response time and locations | Public status page |
| --- | --- |
| <picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/response-time-dark.png"><img src="docs/images/response-time-light.png" alt="Response time chart for 24 hours with the status reported by four check locations"></picture> | <picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/status-page-dark.png"><img src="docs/images/status-page-light.png" alt="Public status page with overall status, uptime figures, an announcement, and daily history per service"></picture> |

The screenshots show demo data.

## Features

- **Checks:** HTTP, keywords, DNS records, SSL certificates, domain expiry, heartbeats for cron jobs, and server metrics.
- **Multi-location incidents:** a failure at one location is shown as a local degradation. An outage is declared only when a majority of locations agree.
- **Alerts:** email, Slack, Telegram, Discord, Microsoft Teams, webhooks, and mobile push, with quiet hours, on-call schedules, and escalation policies.
- **Status pages:** public pages with components, maintenance windows, announcements, and subscribers, plus embeddable SLA badges.
- **Teams:** shared monitorings with admin and member roles.
- **Automation:** REST API, [monitoring as code](docs/monitoring-as-code.md), [Prometheus metrics](docs/integrations/prometheus-grafana.md), and an [MCP server](docs/mcp.md) for AI agents.

The interface, public status pages, and emails are available in English, German, French, and Spanish; public status pages and emails also in Italian and Brazilian Portuguese. The [feature overview](docs/features.md) describes everything in detail.

## How it fits together

This repository contains the core: web interface, API, scheduling, incidents, and notifications. It does not run the website checks itself. For those you need at least one WebGuard Instance.

| Repository | Role |
| --- | --- |
| **webguard** (this one) | Core application, built with Laravel and SvelteKit |
| [webguard-instance](https://github.com/marcel-breuer/webguard-instance) | Go worker that runs the checks from a location and reports results |
| [webguard-server-agent](https://github.com/marcel-breuer/webguard-server-agent) | Optional Linux agent that sends CPU, memory, and load data |
| [webguard-app](https://github.com/marcel-breuer/webguard-app) | iPhone and iPad app |

## Quick start

You need Docker with the Compose plugin.

1. Clone the repository and create the environment file.

   ```bash
   git clone https://github.com/marcel-breuer/webguard.git
   cd webguard
   cp .env.example .env
   echo "base64:$(openssl rand -base64 32)"
   ```

2. Set the printed value as `APP_KEY` in `.env`.

3. Add the local domains to `/etc/hosts`.

   ```text
   127.0.0.1 webguard.test
   127.0.0.1 mailpit.webguard.test
   ```

4. Start the stack, then create the database from a second terminal.

   ```bash
   ./start-dev.sh
   docker compose -f docker-compose.yml -f docker-compose.override.yml exec php php artisan migrate --seed
   ```

Open [http://webguard.test](http://webguard.test). The seeder creates local test accounts with the password `password`; the addresses are in [`UserSeeder.php`](database/seeders/UserSeeder.php).

For production, follow the [installation guide](docs/installation.md#docker-deployment). Do not use the development stack or its credentials on a public server.

## Documentation

- [Documentation index](docs/README.md)
- [Installation and operations](docs/installation.md)
- [Architecture](docs/architecture.md)
- [REST API guide](docs/api/rest-api.md) and [OpenAPI contract](docs/api/openapi.json)

## Contributing

Bug reports and pull requests are welcome. Read the [contributing guide](docs/contributing.md) first. Please report vulnerabilities privately as described in the [security policy](SECURITY.md).

## License

[MIT](LICENSE)
