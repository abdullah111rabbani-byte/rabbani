const crypto = require("crypto");
const db = require("../database/tailor");

const MEASUREMENT_FIELDS = [
    "length", "shoulder", "chest", "waistSuit", "hip", "sleeves", "armhole",
    "neck", "collar", "ban", "upperWaist", "waistTrouser", "shalwar", "pancha"
];
const ORDER_STATUSES = ["Pending", "In Progress", "Ready", "Delivered", "Cancelled"];
const PAYMENT_METHODS = ["Cash", "Easypaisa", "JazzCash", "Bank Transfer", "Other"];
const MAX_BODY_BYTES = 64 * 1024;

class ApiError extends Error {
    constructor(status, message) {
        super(message);
        this.status = status;
    }
}

function isUniqueConstraint(error) {
    return error && (error.errcode === 2067 || error.code === "SQLITE_CONSTRAINT_UNIQUE" || /UNIQUE constraint failed/i.test(error.message));
}

function send(res, status, body) {
    res.writeHead(status, { "Content-Type": "application/json; charset=utf-8", "Cache-Control": "no-store" });
    res.end(JSON.stringify(body));
}

function readBody(req) {
    return new Promise((resolve, reject) => {
        let size = 0;
        let tooLarge = false;
        const chunks = [];
        req.on("data", (chunk) => {
            size += chunk.length;
            if (size > MAX_BODY_BYTES) {
                tooLarge = true;
                chunks.length = 0;
                return;
            }
            if (!tooLarge) chunks.push(chunk);
        });
        req.on("end", () => {
            if (tooLarge) {
                reject(new ApiError(413, "Request is too large."));
                return;
            }
            try {
                resolve(JSON.parse(Buffer.concat(chunks).toString("utf8") || "{}"));
            } catch {
                reject(new ApiError(400, "Request must contain valid JSON."));
            }
        });
        req.on("error", reject);
    });
}

function requiredText(value, label, maxLength = 500) {
    if (typeof value !== "string" || !value.trim() || value.trim().length > maxLength) {
        throw new ApiError(400, `${label} is required and must be no more than ${maxLength} characters.`);
    }
    return value.trim();
}

function optionalText(value, maxLength = 1000) {
    if (value == null) return "";
    if (typeof value !== "string" || value.length > maxLength) {
        throw new ApiError(400, `Text fields must be no more than ${maxLength} characters.`);
    }
    return value.trim();
}

function normalizePhone(phone) {
    const normalized = phone.replace(/[^\d+]/g, "");
    if (!/^\+?\d{7,15}$/.test(normalized)) {
        throw new ApiError(400, "Enter a valid phone number containing 7 to 15 digits.");
    }
    return normalized;
}

function safeMeasurements(input) {
    if (!input || typeof input !== "object" || Array.isArray(input)) {
        throw new ApiError(400, "Measurement data is required.");
    }
    const result = {};
    for (const field of MEASUREMENT_FIELDS) {
        const value = input[field];
        if (value == null || value === "") {
            result[field] = "";
            continue;
        }
        const number = Number(value);
        if (!Number.isFinite(number) || number <= 0 || number > 300) {
            throw new ApiError(400, "Measurements must be positive numbers no greater than 300.");
        }
        result[field] = number;
    }
    return result;
}

function validDate(value, label) {
    if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        throw new ApiError(400, `${label} must be a valid date.`);
    }
    const date = new Date(`${value}T00:00:00.000Z`);
    if (Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== value) {
        throw new ApiError(400, `${label} must be a valid date.`);
    }
    return value;
}

function amount(value, label) {
    const parsed = Number(value);
    if (!Number.isFinite(parsed) || parsed < 0 || parsed > 100000000) {
        throw new ApiError(400, `${label} must be a non-negative amount.`);
    }
    return Math.round((parsed + Number.EPSILON) * 100) / 100;
}

function paymentStatus(total, advance) {
    if (advance <= 0) return "Unpaid";
    return advance >= total ? "Paid" : "Partially Paid";
}

function customerById(id) {
    return db.prepare("SELECT * FROM customers WHERE customer_number = ?").get(id);
}

function validateCustomer(body) {
    const fullName = requiredText(body.fullName, "Full name", 120);
    const phone = requiredText(body.phone, "Phone number", 40);
    const normalizedPhone = normalizePhone(phone);
    const address = requiredText(body.address, "Address", 500);
    return {
        fullName,
        phone,
        phoneNormalized: normalizedPhone,
        whatsapp: optionalText(body.whatsapp, 40),
        address,
        city: optionalText(body.city, 120)
    };
}

function saveCustomer(body, id) {
    const customer = validateCustomer(body);
    try {
        if (id) {
            const existing = customerById(id);
            if (!existing) throw new ApiError(404, "Customer not found.");
            db.prepare(`
                UPDATE customers
                SET full_name = ?, phone = ?, phone_normalized = ?, whatsapp = ?, address = ?, city = ?, updated_at = datetime('now')
                WHERE customer_number = ?
            `).run(customer.fullName, customer.phone, customer.phoneNormalized, customer.whatsapp, customer.address, customer.city, id);
            return customerById(id);
        }
        const result = db.prepare(`
            INSERT INTO customers (full_name, phone, phone_normalized, whatsapp, address, city)
            VALUES (?, ?, ?, ?, ?, ?)
        `).run(customer.fullName, customer.phone, customer.phoneNormalized, customer.whatsapp, customer.address, customer.city);
        const rowId = Number(result.lastInsertRowid);
        const customerNumber = `CUS-${new Date().getFullYear()}-${String(rowId).padStart(6, "0")}`;
        db.prepare("UPDATE customers SET customer_number = ? WHERE id = ?").run(customerNumber, rowId);
        return customerById(customerNumber);
    } catch (error) {
        if (isUniqueConstraint(error)) {
            throw new ApiError(409, "A customer with this phone number already exists. Search for that customer instead.");
        }
        throw error;
    }
}

function customerJson(row) {
    return {
        customerId: row.customer_number,
        fullName: row.full_name,
        phone: row.phone,
        whatsapp: row.whatsapp || "",
        address: row.address,
        city: row.city || ""
    };
}

function latestProfile(customerId) {
    return db.prepare(`
        SELECT unit, measurements_json, created_at
        FROM measurement_profiles WHERE customer_id = ?
        ORDER BY id DESC LIMIT 1
    `).get(customerId);
}

function listOrders() {
    return db.prepare(`
        SELECT o.order_number AS orderNumber, o.order_date AS orderDate, o.delivery_date AS deliveryDate,
               o.status, o.suit_type AS suitType, o.final_total AS finalTotal,
               o.advance_payment AS advancePayment, o.remaining_balance AS remainingBalance,
               o.payment_status AS paymentStatus,
               json_extract(r.snapshot_json, '$.customer.fullName') AS customerName,
               json_extract(r.snapshot_json, '$.customer.phone') AS phone
        FROM orders o JOIN receipts r ON r.order_id = o.id
        ORDER BY o.id DESC LIMIT 100
    `).all();
}

function orderDetails(orderNumber) {
    const row = db.prepare(`
        SELECT o.*, c.customer_number AS customer_number, c.full_name AS customer_name,
               c.phone AS customer_phone, c.whatsapp AS customer_whatsapp,
               c.address AS customer_address, c.city AS customer_city,
               om.unit AS measurement_unit, om.measurements_json,
               om.additional_measurements, om.special_instructions,
               r.receipt_number, r.snapshot_json
        FROM orders o
        JOIN customers c ON c.id = o.customer_id
        JOIN order_measurements om ON om.order_id = o.id
        LEFT JOIN receipts r ON r.order_id = o.id
        WHERE o.order_number = ?
    `).get(orderNumber);
    if (!row) return null;
    const savedCustomer = row.snapshot_json ? JSON.parse(row.snapshot_json).customer : null;
    return {
        orderNumber: row.order_number,
        customer: savedCustomer || {
            customerId: row.customer_number,
            fullName: row.customer_name,
            phone: row.customer_phone,
            whatsapp: row.customer_whatsapp || "",
            address: row.customer_address,
            city: row.customer_city || ""
        },
        suitType: row.suit_type,
        orderDate: row.order_date,
        deliveryDate: row.delivery_date,
        status: row.status,
        stitchingCharges: row.stitching_charges,
        additionalCharges: row.additional_charges,
        discount: row.discount,
        finalTotal: row.final_total,
        advancePayment: row.advance_payment,
        remainingBalance: row.remaining_balance,
        paymentMethod: row.payment_method,
        paymentStatus: row.payment_status,
        measurements: {
            unit: row.measurement_unit,
            values: JSON.parse(row.measurements_json),
            additionalMeasurements: row.additional_measurements,
            specialInstructions: row.special_instructions
        },
        receiptNumber: row.receipt_number,
        createdAt: row.created_at
    };
}

function createOrder(body) {
    const customer = customerById(requiredText(body.customerId, "Customer", 40));
    if (!customer) throw new ApiError(404, "Select a valid customer before saving the order.");
    const measurements = safeMeasurements(body.measurements && body.measurements.values);
    const unit = body.measurements && body.measurements.unit;
    if (!["inches", "centimeters"].includes(unit)) throw new ApiError(400, "Choose inches or centimeters.");
    const additionalMeasurements = optionalText(body.measurements.additionalMeasurements, 3000);
    const specialInstructions = optionalText(body.measurements.specialInstructions, 3000);
    const suitType = requiredText(body.suitType, "Suit type", 100);
    const orderDate = validDate(body.orderDate, "Order date");
    const deliveryDate = validDate(body.deliveryDate, "Delivery date");
    if (deliveryDate < orderDate) throw new ApiError(400, "Delivery date cannot be before the order date.");
    const status = ORDER_STATUSES.includes(body.status) ? body.status : null;
    if (!status) throw new ApiError(400, "Choose a valid order status.");
    const stitching = amount(body.stitchingCharges, "Stitching charges");
    const additional = amount(body.additionalCharges, "Additional charges");
    const discount = amount(body.discount, "Discount");
    const total = Math.round((stitching + additional - discount + Number.EPSILON) * 100) / 100;
    if (total < 0) throw new ApiError(400, "Discount cannot exceed the stitching and additional charges.");
    const advance = amount(body.advancePayment, "Advance payment");
    if (advance > total) throw new ApiError(400, "Advance payment cannot exceed the final total.");
    const method = PAYMENT_METHODS.includes(body.paymentMethod) ? body.paymentMethod : null;
    if (!method) throw new ApiError(400, "Choose a valid payment method.");
    const statusPayment = paymentStatus(total, advance);
    const submissionKey = requiredText(body.submissionKey, "Submission key", 80);

    const duplicate = db.prepare("SELECT order_number FROM orders WHERE submission_key = ?").get(submissionKey);
    if (duplicate) return orderDetails(duplicate.order_number);

    db.exec("BEGIN IMMEDIATE");
    let orderNumber;
    try {
        const result = db.prepare(`
            INSERT INTO orders (
                submission_key, customer_id, suit_type, order_date, delivery_date, status,
                stitching_charges, additional_charges, discount, final_total, advance_payment,
                remaining_balance, payment_method, payment_status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        `).run(
            submissionKey, customer.id, suitType, orderDate, deliveryDate, status,
            stitching, additional, discount, total, advance, Math.round((total - advance + Number.EPSILON) * 100) / 100,
            method, statusPayment
        );
        const orderId = Number(result.lastInsertRowid);
        orderNumber = `GSF-${new Date().getFullYear()}-${String(orderId).padStart(6, "0")}`;
        db.prepare("UPDATE orders SET order_number = ? WHERE id = ?").run(orderNumber, orderId);
        const valuesJson = JSON.stringify(measurements);
        db.prepare(`
            INSERT INTO order_measurements
                (order_id, customer_id, unit, measurements_json, additional_measurements, special_instructions)
            VALUES (?, ?, ?, ?, ?, ?)
        `).run(orderId, customer.id, unit, valuesJson, additionalMeasurements, specialInstructions);
        db.prepare(`
            INSERT INTO payments (order_id, amount, method, status) VALUES (?, ?, ?, ?)
        `).run(orderId, advance, method, statusPayment);

        const receiptNumber = `RCT-${orderNumber}`;
        const snapshot = {
            orderNumber, customer: customerJson(customer), suitType, orderDate, deliveryDate, status,
            stitchingCharges: stitching, additionalCharges: additional, discount, finalTotal: total,
            advancePayment: advance, remainingBalance: total - advance, paymentMethod: method,
            paymentStatus: statusPayment,
            measurements: { unit, values: measurements, additionalMeasurements, specialInstructions }
        };
        db.prepare(`
            INSERT INTO receipts (order_id, receipt_number, snapshot_json) VALUES (?, ?, ?)
        `).run(orderId, receiptNumber, JSON.stringify(snapshot));
        db.exec("COMMIT");
    } catch (error) {
        try {
            db.exec("ROLLBACK");
        } catch (rollbackError) {
            console.error("Tailor order rollback failed:", rollbackError);
        }
        if (isUniqueConstraint(error)) {
            const duplicateOrder = db.prepare("SELECT order_number FROM orders WHERE submission_key = ?").get(submissionKey);
            if (duplicateOrder) return orderDetails(duplicateOrder.order_number);
        }
        throw error;
    }
    const order = orderDetails(orderNumber);
    if (!order) throw new Error("Saved order could not be loaded.");
    return order;
}

module.exports = async function tailorHandler(req, res) {
    try {
        const url = new URL(req.url || "/", `http://${req.headers.host || "localhost"}`);
        const path = url.pathname.replace(/\/+$/, "");
        const segments = path.split("/").filter(Boolean).slice(2);

        if (req.method === "GET" && segments[0] === "customers" && segments.length === 1) {
            const query = (url.searchParams.get("q") || "").trim();
            const pattern = `%${query.replace(/[\\%_]/g, "\\$&")}%`;
            const phonePattern = `%${query.replace(/[^\d+]/g, "").replace(/[\\%_]/g, "\\$&")}%`;
            const rows = db.prepare(`
                SELECT * FROM customers
                WHERE ? = '' OR full_name LIKE ? ESCAPE '\\' COLLATE NOCASE
                    OR customer_number LIKE ? COLLATE NOCASE OR phone LIKE ? COLLATE NOCASE
                    OR phone_normalized LIKE ?
                ORDER BY full_name COLLATE NOCASE LIMIT 25
            `).all(query, pattern, pattern, pattern, phonePattern);
            return send(res, 200, { customers: rows.map(customerJson) });
        }

        if (req.method === "POST" && segments[0] === "customers" && segments.length === 1) {
            const customer = saveCustomer(await readBody(req));
            return send(res, 201, { customer: customerJson(customer) });
        }

        if (req.method === "PUT" && segments[0] === "customers" && segments.length === 2) {
            const customer = saveCustomer(await readBody(req), decodeURIComponent(segments[1]));
            return send(res, 200, { customer: customerJson(customer) });
        }

        if (req.method === "GET" && segments[0] === "customers" && segments[2] === "measurements") {
            const customer = customerById(decodeURIComponent(segments[1]));
            if (!customer) throw new ApiError(404, "Customer not found.");
            const profile = latestProfile(customer.id);
            return send(res, 200, {
                profile: profile
                    ? { unit: profile.unit, values: JSON.parse(profile.measurements_json) }
                    : null
            });
        }

        if (req.method === "PUT" && segments[0] === "customers" && segments[2] === "measurements") {
            const customer = customerById(decodeURIComponent(segments[1]));
            if (!customer) throw new ApiError(404, "Customer not found.");
            const body = await readBody(req);
            if (!["inches", "centimeters"].includes(body.unit)) throw new ApiError(400, "Choose inches or centimeters.");
            const values = safeMeasurements(body.values);
            db.prepare(`
                INSERT INTO measurement_profiles (customer_id, unit, measurements_json) VALUES (?, ?, ?)
            `).run(customer.id, body.unit, JSON.stringify(values));
            return send(res, 201, { profile: { unit: body.unit, values } });
        }

        if (req.method === "GET" && segments[0] === "orders" && segments.length === 1) {
            return send(res, 200, { orders: listOrders() });
        }

        if (req.method === "POST" && segments[0] === "orders" && segments.length === 1) {
            const order = createOrder(await readBody(req));
            return send(res, 201, { order });
        }

        if (req.method === "GET" && segments[0] === "orders" && segments.length === 2) {
            const order = orderDetails(decodeURIComponent(segments[1]));
            if (!order) throw new ApiError(404, "Order not found.");
            return send(res, 200, { order });
        }

        if (req.method === "PATCH" && segments[0] === "orders" && segments[2] === "status") {
            const orderNumber = decodeURIComponent(segments[1]);
            const body = await readBody(req);
            if (!ORDER_STATUSES.includes(body.status)) throw new ApiError(400, "Choose a valid order status.");
            const result = db.prepare("UPDATE orders SET status = ? WHERE order_number = ?").run(body.status, orderNumber);
            if (!result.changes) throw new ApiError(404, "Order not found.");
            return send(res, 200, { order: orderDetails(orderNumber) });
        }

        if (req.method === "GET" && segments[0] === "payments" && segments.length === 1) {
            const payments = db.prepare(`
                SELECT p.id, o.order_number AS orderNumber,
                       json_extract(r.snapshot_json, '$.customer.fullName') AS customerName,
                       p.amount, p.method, p.status, p.created_at AS createdAt
                FROM payments p JOIN orders o ON o.id = p.order_id
                JOIN receipts r ON r.order_id = o.id
                ORDER BY p.id DESC LIMIT 100
            `).all();
            return send(res, 200, { payments });
        }

        if (req.method === "GET" && segments[0] === "receipts" && segments.length === 1) {
            const receipts = db.prepare(`
                SELECT r.receipt_number AS receiptNumber, o.order_number AS orderNumber,
                       json_extract(r.snapshot_json, '$.customer.fullName') AS customerName,
                       r.created_at AS createdAt
                FROM receipts r JOIN orders o ON o.id = r.order_id
                ORDER BY r.id DESC LIMIT 100
            `).all();
            return send(res, 200, { receipts });
        }

        throw new ApiError(404, "Not found.");
    } catch (error) {
        if (error instanceof ApiError) return send(res, error.status, { error: error.message });
        if (isUniqueConstraint(error)) {
            return send(res, 409, { error: "That record already exists." });
        }
        console.error("Tailor API error:", error);
        return send(res, 500, { error: "The request could not be completed. Please try again." });
    }
};
