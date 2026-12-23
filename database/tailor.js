const fs = require("fs");
const path = require("path");
const { DatabaseSync } = require("node:sqlite");

const databasePath = process.env.TAILOR_DB_PATH || path.join(__dirname, "..", ".data", "tailor.sqlite");
fs.mkdirSync(path.dirname(databasePath), { recursive: true });

const db = new DatabaseSync(databasePath);
db.exec(`
    PRAGMA foreign_keys = ON;
    PRAGMA busy_timeout = 5000;

    CREATE TABLE IF NOT EXISTS customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_number TEXT UNIQUE,
        full_name TEXT NOT NULL,
        phone TEXT NOT NULL,
        phone_normalized TEXT NOT NULL UNIQUE,
        whatsapp TEXT,
        address TEXT NOT NULL,
        city TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
    CREATE INDEX IF NOT EXISTS idx_customers_name ON customers(full_name COLLATE NOCASE);
    CREATE INDEX IF NOT EXISTS idx_customers_phone ON customers(phone_normalized);

    CREATE TABLE IF NOT EXISTS measurement_profiles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
        unit TEXT NOT NULL CHECK (unit IN ('inches', 'centimeters')),
        measurements_json TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
    CREATE INDEX IF NOT EXISTS idx_measurement_profiles_customer
        ON measurement_profiles(customer_id, created_at DESC);

    CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_number TEXT UNIQUE,
        submission_key TEXT NOT NULL UNIQUE,
        customer_id INTEGER NOT NULL REFERENCES customers(id),
        suit_type TEXT NOT NULL,
        order_date TEXT NOT NULL,
        delivery_date TEXT NOT NULL,
        status TEXT NOT NULL CHECK (status IN ('Pending', 'In Progress', 'Ready', 'Delivered', 'Cancelled')),
        stitching_charges REAL NOT NULL CHECK (stitching_charges >= 0),
        additional_charges REAL NOT NULL CHECK (additional_charges >= 0),
        discount REAL NOT NULL CHECK (discount >= 0),
        final_total REAL NOT NULL CHECK (final_total >= 0),
        advance_payment REAL NOT NULL CHECK (advance_payment >= 0),
        remaining_balance REAL NOT NULL CHECK (remaining_balance >= 0),
        payment_method TEXT NOT NULL CHECK (payment_method IN ('Cash', 'Easypaisa', 'JazzCash', 'Bank Transfer', 'Other')),
        payment_status TEXT NOT NULL CHECK (payment_status IN ('Unpaid', 'Partially Paid', 'Paid')),
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
    CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id, created_at DESC);
    CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status);
    CREATE INDEX IF NOT EXISTS idx_orders_delivery_date ON orders(delivery_date);

    CREATE TABLE IF NOT EXISTS order_measurements (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,
        customer_id INTEGER NOT NULL REFERENCES customers(id),
        unit TEXT NOT NULL CHECK (unit IN ('inches', 'centimeters')),
        measurements_json TEXT NOT NULL,
        additional_measurements TEXT NOT NULL DEFAULT '',
        special_instructions TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );

    CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
        amount REAL NOT NULL CHECK (amount >= 0),
        method TEXT NOT NULL CHECK (method IN ('Cash', 'Easypaisa', 'JazzCash', 'Bank Transfer', 'Other')),
        status TEXT NOT NULL CHECK (status IN ('Unpaid', 'Partially Paid', 'Paid')),
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
    CREATE INDEX IF NOT EXISTS idx_payments_order ON payments(order_id, created_at DESC);

    CREATE TABLE IF NOT EXISTS receipts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,
        receipt_number TEXT NOT NULL UNIQUE,
        snapshot_json TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
`);

module.exports = db;
