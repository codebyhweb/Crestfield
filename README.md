# Crestfield College

> Complete secondary school management — admissions to results to fees.

`PHP 8.3` · `MySQL` · `JavaScript` · `Paystack`

---

## Overview

A full school administration system covering the entire academic and administrative cycle: online
admissions, staff and student records, class and subject assignment, term results with grading rules,
fee invoices and the parent portal.

## Features

- Online admission applications with document upload
- Staff, student and parent accounts with scoped roles
- Results entry, grading bands and report cards
- Fee invoicing and payment records
- Parent portal for results, fees and notices
- Paystack payment integration

## Tech Stack

- PHP 8.3
- MySQL
- JavaScript
- Paystack

## Project Structure

```
crestfield/
├── `admission/`, `staff/`, `student/`, `parent/`, `manage/` — role areas
├── `core/` — framework core
├── `ajax/` — async endpoints
├── `api/` — mobile API
```

## Getting Started

```bash
git clone https://github.com/codebyhweb/Crestfield
```

```
cp .env.example .env
```

```
import the schema and set `DB_*` in `.env`
```

## Configuration

Secrets are never committed. Copy `.env.example` to `.env` and supply your own values.

Session-based auth with per-role route guards. Payments are handled by Paystack.

## License

MIT — see [LICENSE](LICENSE).

---

Built by [CodeByHWeb](https://github.com/codebyhweb).
