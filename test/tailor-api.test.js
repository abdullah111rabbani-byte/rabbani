const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { after, before, test } = require("node:test");

const tempDir = fs.mkdtempSync(path.join(os.tmpdir(), "tailor-api-test-"));
process.env.TAILOR_DB_PATH = path.join(tempDir, "test.sqlite");
const server = require("../server");

let baseUrl;
let customer;
let order;

before(async () => {
    await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
    baseUrl = `http://127.0.0.1:${server.address().port}/api/tailor`;
});

after(async () => {
    await new Promise((resolve) => server.close(resolve));
    fs.rmSync(tempDir, { recursive: true, force: true });
});

async function request(route, options = {}) {
    const response = await fetch(`${baseUrl}${route}`, {
        ...options,
        headers: { ...(options.body ? { "Content-Type": "application/json" } : {}), ...(options.headers || {}) }
    });
    return { status: response.status, body: await response.json() };
}

test("customers, reusable measurements, transactional orders, payments, receipts, and status updates", async () => {
    const invalidCustomer = await request("/customers", {
        method: "POST",
        body: JSON.stringify({ fullName: "Incomplete", phone: "", address: "" })
    });
    assert.equal(invalidCustomer.status, 400);

    const createdCustomer = await request("/customers", {
        method: "POST",
        body: JSON.stringify({
            fullName: "Test Tailor Customer",
            phone: "0300-1234567",
            whatsapp: "",
            address: "House 10, Sector I-9",
            city: "Islamabad"
        })
    });
    assert.equal(createdCustomer.status, 201);
    customer = createdCustomer.body.customer;
    assert.match(customer.customerId, /^CUS-\d{4}-\d{6}$/);

    const duplicate = await request("/customers", {
        method: "POST",
        body: JSON.stringify({
            fullName: "Duplicate",
            phone: "0300 123 4567",
            address: "Different address"
        })
    });
    assert.equal(duplicate.status, 409);

    const phoneSearch = await request(`/customers?q=${encodeURIComponent("0300-123-4567")}`);
    assert.equal(phoneSearch.body.customers[0].customerId, customer.customerId);

    const fields = ["length", "shoulder", "chest", "waistSuit", "hip", "sleeves", "armhole", "neck", "collar", "ban", "upperWaist", "waistTrouser", "shalwar", "pancha"];
    const measurements = Object.fromEntries(fields.map((field, index) => [field, index + 16.5]));
    const savedProfile = await request(`/customers/${customer.customerId}/measurements`, {
        method: "PUT",
        body: JSON.stringify({ unit: "inches", values: measurements })
    });
    assert.equal(savedProfile.status, 201);
    assert.equal(savedProfile.body.profile.values.chest, 18.5);

    const invalidMeasurement = await request(`/customers/${customer.customerId}/measurements`, {
        method: "PUT",
        body: JSON.stringify({ unit: "inches", values: { ...measurements, chest: -1 } })
    });
    assert.equal(invalidMeasurement.status, 400);

    const payload = {
        customerId: customer.customerId,
        suitType: "2-Piece Suit",
        orderDate: "2026-12-23",
        deliveryDate: "2027-01-06",
        status: "Pending",
        stitchingCharges: 1500,
        additionalCharges: 200,
        discount: 100,
        advancePayment: 500,
        paymentMethod: "Cash",
        measurements: {
            unit: "inches",
            values: measurements,
            additionalMeasurements: "Sleeve opening 7.5",
            specialInstructions: "Classic cut"
        },
        submissionKey: "test-submission-1"
    };
    const createdOrder = await request("/orders", { method: "POST", body: JSON.stringify(payload) });
    assert.equal(createdOrder.status, 201);
    order = createdOrder.body.order;
    assert.match(order.orderNumber, /^GSF-\d{4}-\d{6}$/);
    assert.equal(order.finalTotal, 1600);
    assert.equal(order.remainingBalance, 1100);
    assert.equal(order.paymentStatus, "Partially Paid");
    assert.equal(order.measurements.values.pancha, measurements.pancha);
    assert.ok(order.receiptNumber);

    const repeatedSubmission = await request("/orders", { method: "POST", body: JSON.stringify(payload) });
    assert.equal(repeatedSubmission.status, 201);
    assert.equal(repeatedSubmission.body.order.orderNumber, order.orderNumber);

    const overpayment = await request("/orders", {
        method: "POST",
        body: JSON.stringify({ ...payload, submissionKey: "test-submission-2", advancePayment: 1601 })
    });
    assert.equal(overpayment.status, 400);

    const updatedProfile = await request(`/customers/${customer.customerId}/measurements`, {
        method: "PUT",
        body: JSON.stringify({ unit: "centimeters", values: { ...measurements, chest: 47 } })
    });
    assert.equal(updatedProfile.status, 201);
    const latestProfile = await request(`/customers/${customer.customerId}/measurements`);
    assert.equal(latestProfile.body.profile.unit, "centimeters");
    assert.equal(latestProfile.body.profile.values.chest, 47);
    const savedOrder = await request(`/orders/${order.orderNumber}`);
    assert.equal(savedOrder.body.order.measurements.unit, "inches");
    assert.equal(savedOrder.body.order.measurements.values.chest, 18.5);

    const updatedCustomer = await request(`/customers/${customer.customerId}`, {
        method: "PUT",
        body: JSON.stringify({
            fullName: "Updated Profile Name",
            phone: customer.phone,
            whatsapp: customer.whatsapp,
            address: customer.address,
            city: customer.city
        })
    });
    assert.equal(updatedCustomer.status, 200);
    const historicalOrder = await request(`/orders/${order.orderNumber}`);
    assert.equal(historicalOrder.body.order.customer.fullName, "Test Tailor Customer");

    const orders = await request("/orders");
    assert.equal(orders.body.orders.length, 1);
    assert.equal(orders.body.orders[0].customerName, "Test Tailor Customer");
    const payments = await request("/payments");
    assert.equal(payments.body.payments.length, 1);
    assert.equal(payments.body.payments[0].amount, 500);
    assert.equal(payments.body.payments[0].customerName, "Test Tailor Customer");
    const receipts = await request("/receipts");
    assert.equal(receipts.body.receipts.length, 1);
    assert.equal(receipts.body.receipts[0].customerName, "Test Tailor Customer");

    const updatedStatus = await request(`/orders/${order.orderNumber}/status`, {
        method: "PATCH",
        body: JSON.stringify({ status: "In Progress" })
    });
    assert.equal(updatedStatus.status, 200);
    assert.equal(updatedStatus.body.order.status, "In Progress");

    const paid = await request("/orders", {
        method: "POST",
        body: JSON.stringify({ ...payload, submissionKey: "test-submission-paid", advancePayment: 1600 })
    });
    assert.equal(paid.body.order.paymentStatus, "Paid");
    const unpaid = await request("/orders", {
        method: "POST",
        body: JSON.stringify({ ...payload, submissionKey: "test-submission-unpaid", advancePayment: 0 })
    });
    assert.equal(unpaid.body.order.paymentStatus, "Unpaid");
});
