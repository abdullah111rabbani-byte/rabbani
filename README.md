# Rabbani Portfolio & Golden Stitch Tailor Desk

The repository contains the existing static portfolio and a separate, local
order-management module at `/tailor-system/`. The portfolio remains the default
home page.

## Run locally

Use Node.js 22.13 or newer (the tailor desk uses Node's built-in SQLite module):

```sh
npm start
```

Open [http://localhost:3000/tailor-system/](http://localhost:3000/tailor-system/).
The app creates its SQLite database at `.data/tailor.sqlite`; this directory is
ignored by Git. Set `TAILOR_DB_PATH` to use a different database file. The
server binds to `127.0.0.1` and is intended for a local workspace; do not expose
it to a network without adding authentication and deployment-specific security.

## Tailor desk features

- Three-step customer, measurements, and payment/order workflow.
- Existing customer search, duplicate phone protection, customer editing, and
  reusable measurement profiles.
- Decimal measurements in inches or centimeters, with an order-specific
  measurement snapshot.
- Transactional order, payment, and receipt creation with generated IDs.
- Order, payment, and receipt lists, printable receipts, and order status
  updates.
- Responsive black-and-gold interface.

The existing GitHub Pages workflow only serves static files. GitHub Pages does
not run this Node API or SQLite database, so the complete order workflow is
available when running the local Node server. A public deployment needs a
Node-capable host, persistent storage, network binding, and authentication
before it can be exposed safely. No production credentials or real customer
records are included in this repository.

The GitHub Pages preview at
`https://abdullah111rabbani-byte.github.io/rabbani/tailor-system/?demo=1` runs
in temporary browser memory only. Do not enter real customer information there.

## Tests

```sh
npm test
```

## Complete PHP/MySQL Tailor Application

The uploaded full application is available in [`tailor-shop/`](tailor-shop/).
It includes authentication, customer and measurement management, atomic
order/payment creation, receipts, reports, settings, and role-based access.

To run it locally with Docker:

```sh
cd tailor-shop
docker network create tailor-net
docker run -d --name tailor-db --network tailor-net \
  -e MYSQL_DATABASE=golden_stitch_db \
  -e MYSQL_ROOT_PASSWORD=golden-stitch-local-root \
  -e MYSQL_USER=golden_stitch \
  -e MYSQL_PASSWORD=golden-stitch-local \
  -v tailor_mysql:/var/lib/mysql mysql:8.0
docker build -t golden-tailor:live .
docker run -d --name tailor-app --network tailor-net \
  -e GS_DB_HOST=tailor-db -e GS_DB_NAME=golden_stitch_db \
  -e GS_DB_USER=golden_stitch -e GS_DB_PASS=golden-stitch-local \
  -p 8088:80 golden-tailor:live
```

Open `http://localhost:8088/`. The migration creates the default accounts;
change their passwords immediately after first login. The PHP app is designed
for MySQL/PHP hosting and cannot run on GitHub Pages.
