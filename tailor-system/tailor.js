(() => {
    "use strict";

    const API = "/api/tailor";
    const measurementLabels = [
        ["length", "Length"], ["shoulder", "Shoulder"], ["chest", "Chest"],
        ["waistSuit", "Waist (Suit)"], ["hip", "Hip"], ["sleeves", "Sleeves"],
        ["armhole", "Armhole"], ["neck", "Neck"], ["collar", "Collar"],
        ["ban", "Ban"], ["upperWaist", "Upper Waist"],
        ["waistTrouser", "Waist (Trouser/Shalwar)"], ["shalwar", "Shalwar"], ["pancha", "Pancha"]
    ];
    const demoMode = new URLSearchParams(window.location.search).get("demo") === "1";
    const demoStore = {
        customers: [],
        profiles: new Map(),
        orders: [],
        payments: [],
        receipts: [],
        nextCustomer: 1,
        nextOrder: 1
    };
    const state = { page: "orders", step: 1, customer: null, profileCustomerId: null, order: null, dirty: false, searchTimer: null };
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const money = (value) => `Rs ${Number(value || 0).toLocaleString("en-PK", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const localDate = (date = new Date()) => {
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");
        return `${date.getFullYear()}-${month}-${day}`;
    };
    const escapeHtml = (value) => String(value == null ? "" : value).replace(/[&<>"']/g, (char) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
    })[char]);
    const makeSubmissionKey = () => window.crypto && crypto.randomUUID
        ? crypto.randomUUID()
        : `order-${Date.now()}-${Math.random().toString(36).slice(2)}`;

    function demoApi(path, options) {
        const url = new URL(`${API}${path}`, window.location.origin);
        const parts = url.pathname.split("/").filter(Boolean).slice(2);
        const method = options.method || "GET";
        const payload = options.body ? JSON.parse(options.body) : {};
        const fail = (message) => { throw new Error(message); };
        const getOrder = (orderNumber) => demoStore.orders.find((item) => item.orderNumber === orderNumber);
        const normalizePhone = (phone) => String(phone || "").replace(/[^\d+]/g, "");

        if (parts[0] === "customers" && parts.length === 1 && method === "GET") {
            const query = (url.searchParams.get("q") || "").trim().toLowerCase();
            const phoneQuery = normalizePhone(query);
            return { customers: demoStore.customers.filter((customer) =>
                !query || customer.fullName.toLowerCase().includes(query) ||
                    customer.customerId.toLowerCase().includes(query) ||
                    customer.phone.toLowerCase().includes(query) ||
                    Boolean(phoneQuery) && normalizePhone(customer.phone).includes(phoneQuery)) };
        }

        if (parts[0] === "customers" && parts.length === 1 && method === "POST") {
            if (demoStore.customers.some((item) => normalizePhone(item.phone) === normalizePhone(payload.phone))) {
                return fail("A customer with this phone number already exists. Search for that customer instead.");
            }
            const customer = {
                ...payload,
                customerId: `CUS-DEMO-${String(demoStore.nextCustomer++).padStart(4, "0")}`
            };
            demoStore.customers.push(customer);
            return { customer };
        }

        if (parts[0] === "customers" && parts.length === 2 && method === "PUT") {
            const index = demoStore.customers.findIndex((item) => item.customerId === decodeURIComponent(parts[1]));
            if (index < 0) return fail("Customer not found in this demo session.");
            if (demoStore.customers.some((item, itemIndex) =>
                itemIndex !== index && normalizePhone(item.phone) === normalizePhone(payload.phone))) {
                return fail("A customer with this phone number already exists. Search for that customer instead.");
            }
            demoStore.customers[index] = { ...payload, customerId: demoStore.customers[index].customerId };
            return { customer: demoStore.customers[index] };
        }

        if (parts[0] === "customers" && parts[2] === "measurements") {
            const customerId = decodeURIComponent(parts[1]);
            if (!demoStore.customers.some((item) => item.customerId === customerId)) return fail("Customer not found in this demo session.");
            if (method === "GET") return { profile: demoStore.profiles.get(customerId) || null };
            if (method === "PUT") {
                const profile = { unit: payload.unit, values: payload.values };
                demoStore.profiles.set(customerId, profile);
                return { profile };
            }
        }

        if (parts[0] === "orders" && parts.length === 1 && method === "GET") {
            return { orders: demoStore.orders.map((item) => ({
                orderNumber: item.orderNumber,
                orderDate: item.orderDate,
                deliveryDate: item.deliveryDate,
                status: item.status,
                suitType: item.suitType,
                finalTotal: item.finalTotal,
                advancePayment: item.advancePayment,
                remainingBalance: item.remainingBalance,
                paymentStatus: item.paymentStatus,
                customerName: item.customer.fullName,
                phone: item.customer.phone
            })).reverse() };
        }

        if (parts[0] === "orders" && parts.length === 1 && method === "POST") {
            const duplicate = demoStore.orders.find((item) => item.submissionKey === payload.submissionKey);
            if (duplicate) return { order: duplicate };
            const total = Math.round((Number(payload.stitchingCharges) + Number(payload.additionalCharges) - Number(payload.discount) + Number.EPSILON) * 100) / 100;
            const advance = Number(payload.advancePayment);
            const paymentStatus = advance <= 0 ? "Unpaid" : advance >= total ? "Paid" : "Partially Paid";
            const orderNumber = `GSF-DEMO-${String(demoStore.nextOrder++).padStart(4, "0")}`;
            const order = {
                ...payload,
                orderNumber,
                customer: { ...demoStore.customers.find((item) => item.customerId === payload.customerId) },
                finalTotal: total,
                remainingBalance: Math.round((total - advance + Number.EPSILON) * 100) / 100,
                paymentStatus,
                receiptNumber: `RCT-${orderNumber}`,
                createdAt: new Date().toISOString()
            };
            demoStore.orders.push(order);
            demoStore.payments.push({
                orderNumber, customerName: order.customer.fullName, amount: advance,
                method: payload.paymentMethod, status: paymentStatus, createdAt: order.createdAt
            });
            demoStore.receipts.push({
                receiptNumber: order.receiptNumber, orderNumber, customerName: order.customer.fullName,
                createdAt: order.createdAt
            });
            return { order };
        }

        if (parts[0] === "orders" && parts[2] === "status" && method === "PATCH") {
            const order = getOrder(decodeURIComponent(parts[1]));
            if (!order) return fail("Order not found in this demo session.");
            order.status = payload.status;
            return { order };
        }

        if (parts[0] === "orders" && parts.length === 2 && method === "GET") {
            const order = getOrder(decodeURIComponent(parts[1]));
            return order ? { order } : fail("Order not found in this demo session.");
        }

        if (parts[0] === "payments" && method === "GET") return { payments: [...demoStore.payments].reverse() };
        if (parts[0] === "receipts" && method === "GET") return { receipts: [...demoStore.receipts].reverse() };
        return fail("This action is unavailable in the public demo.");
    }

    async function api(path, options = {}) {
        if (demoMode) return demoApi(path, options);
        const response = await fetch(`${API}${path}`, {
            ...options,
            headers: { ...(options.body ? { "Content-Type": "application/json" } : {}), ...(options.headers || {}) }
        });
        let body;
        try {
            body = await response.json();
        } catch {
            throw new Error("The server returned an unreadable response.");
        }
        if (!response.ok) throw new Error(body.error || `Request failed (${response.status}).`);
        return body;
    }

    function showNotice(message, type = "") {
        const notice = $("#notice");
        notice.textContent = message;
        notice.className = `notice${type ? ` ${type}` : ""}`;
        notice.hidden = false;
        window.clearTimeout(showNotice.timer);
        showNotice.timer = window.setTimeout(() => { notice.hidden = true; }, 6500);
    }

    function setPage(page) {
        if (state.dirty && page !== "new-order" && !window.confirm("Discard this unsaved order and return to the workspace?")) return;
        state.page = page;
        state.dirty = false;
        $("#page-title").textContent = ({ orders: "Orders", payments: "Payments", receipts: "Receipts", "new-order": "New Order" })[page];
        $$(".nav-item").forEach((item) => item.classList.toggle("active", item.dataset.page === page));
        $("#orders-page").hidden = page !== "orders";
        $("#payments-page").hidden = page !== "payments";
        $("#receipts-page").hidden = page !== "receipts";
        $("#new-order-page").hidden = page !== "new-order";
        $("#top-new-order").hidden = page === "new-order";
        $("#notice").hidden = true;
        if (page === "orders") loadOrders();
        if (page === "payments") loadPayments();
        if (page === "receipts") loadReceipts();
        window.scrollTo({ top: 0, behavior: "smooth" });
    }

    function updateStep(step) {
        state.step = step;
        $$("[data-step-panel]").forEach((panel) => { panel.hidden = Number(panel.dataset.stepPanel) !== step; });
        $$("[data-step-indicator]").forEach((item) => {
            const number = Number(item.dataset.stepIndicator);
            item.classList.toggle("active", number === step);
            item.classList.toggle("complete", number < step);
            if (number < step) item.setAttribute("aria-label", `Step ${number}, completed`);
            else if (number === step) item.setAttribute("aria-current", "step");
            else { item.removeAttribute("aria-current"); item.setAttribute("aria-label", `Step ${number}, pending`); }
        });
        if (step === 2) {
            $("#measurement-customer").innerHTML = `<strong>${escapeHtml(state.customer.customerId)} · ${escapeHtml(state.customer.fullName)}</strong><span> ${escapeHtml(state.customer.phone)}</span>`;
            loadMeasurementProfile();
        }
        if (step === 3) updateSummary();
        window.scrollTo({ top: 0, behavior: "smooth" });
    }

    function buildMeasurementInputs() {
        $("#measurement-fields").innerHTML = measurementLabels.map(([key, label]) => `
            <div class="measurement-field">
                <label for="measure-${key}">${label}</label>
                <input id="measure-${key}" name="${key}" type="number" min="0.1" max="300" step="0.1" inputmode="decimal" placeholder="e.g. 17.5">
            </div>`).join("");
    }

    function readMeasurements() {
        const values = {};
        for (const [key] of measurementLabels) {
            const raw = $(`#measure-${key}`).value.trim();
            if (!raw) {
                values[key] = "";
                continue;
            }
            const value = Number(raw);
            if (!Number.isFinite(value) || value <= 0 || value > 300) {
                throw new Error(`${measurementLabels.find(([field]) => field === key)[1]} must be a positive number no greater than 300.`);
            }
            values[key] = value;
        }
        return values;
    }

    function fillCustomer(customer) {
        const previousId = state.customer && state.customer.customerId;
        state.customer = customer;
        if (previousId !== customer.customerId) state.profileCustomerId = null;
        $("#customer-id").value = customer.customerId || "";
        $("#customer-name").value = customer.fullName || "";
        $("#customer-phone").value = customer.phone || "";
        $("#customer-whatsapp").value = customer.whatsapp || "";
        $("#customer-address").value = customer.address || "";
        $("#customer-city").value = customer.city || "";
        $("#customer-search").value = "";
        $("#customer-results").hidden = true;
        $("#customer-preview").hidden = false;
        renderCustomerPreview(customer);
        state.dirty = true;
    }

    function renderCustomerPreview(customer) {
        $("#customer-preview").innerHTML = `<strong>${escapeHtml(customer.fullName)}</strong> &nbsp;·&nbsp;
            <span>${escapeHtml(customer.customerId || "New customer")}</span>
            <span>${escapeHtml(customer.phone)}</span>
            <span>${escapeHtml([customer.address, customer.city].filter(Boolean).join(", "))}</span>`;
    }

    function formCustomer() {
        return {
            customerId: $("#customer-id").value.trim(),
            fullName: $("#customer-name").value.trim(),
            phone: $("#customer-phone").value.trim(),
            whatsapp: $("#customer-whatsapp").value.trim(),
            address: $("#customer-address").value.trim(),
            city: $("#customer-city").value.trim()
        };
    }

    function validateCustomer() {
        const customer = formCustomer();
        if (!customer.fullName || !customer.phone || !customer.address) {
            throw new Error("Enter the customer’s full name, phone number, and complete address.");
        }
        if (customer.fullName.length > 120 || customer.phone.length > 40 || customer.address.length > 500) {
            throw new Error("One or more customer fields are too long.");
        }
        return customer;
    }

    async function saveCustomer() {
        const customer = validateCustomer();
        const method = customer.customerId ? "PUT" : "POST";
        const path = customer.customerId ? `/customers/${encodeURIComponent(customer.customerId)}` : "/customers";
        const result = await api(path, { method, body: JSON.stringify(customer) });
        fillCustomer(result.customer);
        return result.customer;
    }

    async function handleSaveCustomer() {
        const button = $("#save-customer");
        button.disabled = true;
        try {
            const customer = await saveCustomer();
            showNotice(`Customer ${customer.customerId} saved successfully.`, "success");
        } catch (error) {
            showNotice(error.message, "error");
        } finally {
            button.disabled = false;
        }
    }

    async function nextStep(next) {
        try {
            if (state.step === 1) {
                state.customer = await saveCustomer();
            } else if (state.step === 2) {
                const values = readMeasurements();
                await api(`/customers/${encodeURIComponent(state.customer.customerId)}/measurements`, {
                    method: "PUT",
                    body: JSON.stringify({ unit: $("#measurement-unit").value, values })
                });
            }
            updateStep(next);
            $("#notice").hidden = true;
        } catch (error) {
            showNotice(error.message, "error");
        }
    }

    async function searchCustomers(query) {
        if (!query.trim()) {
            $("#customer-results").hidden = true;
            return;
        }
        try {
            const result = await api(`/customers?q=${encodeURIComponent(query.trim())}`);
            if ($("#customer-search").value.trim() !== query.trim()) return;
            const list = $("#customer-results");
            if (!result.customers.length) {
                list.innerHTML = `<div class="customer-option"><span><strong>No matching customer</strong><small>Use “New customer” to create a profile.</small></span></div>`;
            } else {
                list.innerHTML = result.customers.map((customer, index) => `
                    <button class="customer-option" type="button" role="option" data-customer-index="${index}">
                        <span><strong>${escapeHtml(customer.fullName)}</strong><small>${escapeHtml(customer.phone)}</small></span>
                        <span>${escapeHtml(customer.customerId)}</span>
                    </button>`).join("");
                list._customers = result.customers;
            }
            list.hidden = false;
        } catch (error) {
            showNotice(error.message, "error");
        }
    }

    async function loadMeasurementProfile() {
        const customerId = state.customer.customerId;
        if (state.profileCustomerId === customerId) return;
        state.profileCustomerId = customerId;
        $("#measurement-unit").value = "inches";
        measurementLabels.forEach(([key]) => { $(`#measure-${key}`).value = ""; });
        $("#additional-measurements").value = "";
        $("#special-instructions").value = "";
        try {
            const result = await api(`/customers/${encodeURIComponent(customerId)}/measurements`);
            if (!state.customer || state.customer.customerId !== customerId || state.step !== 2) return;
            if (!result.profile) return;
            $("#measurement-unit").value = result.profile.unit;
            for (const [key] of measurementLabels) {
                const input = $(`#measure-${key}`);
                input.value = result.profile.values[key] ?? "";
            }
            showNotice("Saved measurements loaded. Review or edit them before continuing.", "success");
        } catch (error) {
            state.profileCustomerId = null;
            showNotice(error.message, "error");
        }
    }

    function resetMeasurements() {
        if (!window.confirm("Clear all measurement values and notes?")) return;
        $("#measurement-unit").value = "inches";
        measurementLabels.forEach(([key]) => { $(`#measure-${key}`).value = ""; });
        $("#additional-measurements").value = "";
        $("#special-instructions").value = "";
        state.dirty = true;
    }

    function valuesForOrder() {
        return {
            unit: $("#measurement-unit").value,
            values: readMeasurements(),
            additionalMeasurements: $("#additional-measurements").value.trim(),
            specialInstructions: $("#special-instructions").value.trim()
        };
    }

    function calculate() {
        const stitching = Math.max(0, Number($("#stitching-charges").value) || 0);
        const additional = Math.max(0, Number($("#additional-charges").value) || 0);
        const discount = Math.max(0, Number($("#discount").value) || 0);
        const advance = Math.max(0, Number($("#advance-payment").value) || 0);
        const total = Math.round((stitching + additional - discount + Number.EPSILON) * 100) / 100;
        const remaining = Math.round((total - advance + Number.EPSILON) * 100) / 100;
        const status = advance === 0 ? "Unpaid" : advance >= total && total >= 0 ? "Paid" : "Partially Paid";
        $("#final-total").textContent = money(total);
        $("#remaining-balance").textContent = money(remaining);
        $("#payment-status").textContent = status;
        return { stitching, additional, discount, advance, total, remaining, status };
    }

    function summaryGroup(title, pairs) {
        return `<div class="summary-block"><h5>${escapeHtml(title)}</h5><div class="summary-items">${pairs.map(([label, value, wide]) => `
            <div class="summary-item${wide ? " wide" : ""}"><small>${escapeHtml(label)}</small><strong>${escapeHtml(value || "—")}</strong></div>`).join("")}</div></div>`;
    }

    function updateSummary() {
        const customer = formCustomer();
        const payment = calculate();
        let measurements;
        try { measurements = readMeasurements(); } catch { measurements = {}; }
        const dateFormat = (value) => value ? new Date(`${value}T00:00:00`).toLocaleDateString() : "—";
        const measurementSummary = measurementLabels.map(([key, label]) => [label, measurements[key] ? `${measurements[key]} ${$("#measurement-unit").value === "inches" ? "in" : "cm"}` : "—"]);
        $("#order-summary").innerHTML = [
            summaryGroup("Customer details", [
                ["Customer ID", customer.customerId], ["Full name", customer.fullName], ["Phone", customer.phone],
                ["WhatsApp", customer.whatsapp], ["Address", customer.address, true], ["City", customer.city]
            ]),
            summaryGroup("Order & payment", [
                ["Suit type", $("#suit-type").value], ["Order date", dateFormat($("#order-date").value)],
                ["Delivery date", dateFormat($("#delivery-date").value)], ["Initial status", $("#order-status").value],
                ["Final total", money(payment.total)], ["Advance payment", money(payment.advance)],
                ["Remaining balance", money(payment.remaining)], ["Payment method", $("#payment-method").value],
                ["Payment status", payment.status]
            ]),
            `<div class="summary-block"><h5>Suit measurements · ${escapeHtml($("#measurement-unit").value)}</h5><div class="summary-measurements">${measurementSummary.map(([label, value]) => `
                <div class="summary-item"><small>${escapeHtml(label)}</small><strong>${escapeHtml(value)}</strong></div>`).join("")}</div></div>`,
            summaryGroup("Additional information", [
                ["Additional measurements", $("#additional-measurements").value, true],
                ["Special instructions", $("#special-instructions").value, true]
            ])
        ].join("");
    }

    function validateOrder() {
        if (!state.customer || !state.customer.customerId) throw new Error("Save or select a customer before creating the order.");
        const orderDate = $("#order-date").value;
        const deliveryDate = $("#delivery-date").value;
        if (!orderDate || !deliveryDate) throw new Error("Choose both the order date and delivery date.");
        if (deliveryDate < orderDate) throw new Error("Delivery date cannot be before the order date.");
        readMeasurements();
        const payment = calculate();
        if (payment.total < 0) throw new Error("Discount cannot exceed the total charges.");
        if (payment.advance > payment.total) throw new Error("Advance payment cannot exceed the final total.");
    }

    function getOrderPayload() {
        validateOrder();
        const payment = calculate();
        return {
            customerId: state.customer.customerId,
            suitType: $("#suit-type").value,
            orderDate: $("#order-date").value,
            deliveryDate: $("#delivery-date").value,
            status: $("#order-status").value,
            stitchingCharges: payment.stitching,
            additionalCharges: payment.additional,
            discount: payment.discount,
            advancePayment: payment.advance,
            paymentMethod: $("#payment-method").value,
            measurements: valuesForOrder(),
            submissionKey: $("#order-form").dataset.submissionKey
        };
    }

    function setSuccess(order) {
        state.order = order;
        $("#order-form").hidden = true;
        $(".stepper").hidden = true;
        $("#success-panel").hidden = false;
        $("#success-panel").innerHTML = `
            <span class="success-mark" aria-hidden="true">✓</span>
            <p class="eyebrow">${demoMode ? "DEMO PREVIEW · NOT SAVED" : "ORDER CREATED SUCCESSFULLY"}</p>
            <h3>${demoMode ? "Your demo order is ready" : "Your order is saved"}</h3>
            <div class="success-order-number">${escapeHtml(order.orderNumber)}</div>
            <p>${escapeHtml(order.customer.fullName)} · ${escapeHtml(order.suitType)} · ${money(order.finalTotal)}${demoMode ? "<br>Nothing was saved to a database." : ""}</p>
            <div class="success-actions">
                <button class="button button-outline" id="view-created-order" type="button">View Order</button>
                <button class="button button-outline" id="print-created-receipt" type="button">Print Receipt</button>
                <button class="button button-gold" id="create-another-order" type="button">＋ New Order</button>
            </div>`;
        $("#view-created-order").addEventListener("click", () => openOrder(order.orderNumber));
        $("#print-created-receipt").addEventListener("click", () => printReceipt(order));
        $("#create-another-order").addEventListener("click", startNewOrder);
        state.dirty = false;
        showNotice(demoMode ? `Demo order ${order.orderNumber} is temporary and was not saved.` : `Order ${order.orderNumber} and receipt saved successfully.`, "success");
    }

    async function saveOrder() {
        const button = $("#save-order");
        button.disabled = true;
        button.textContent = "Saving order…";
        try {
            const result = await api("/orders", { method: "POST", body: JSON.stringify(getOrderPayload()) });
            setSuccess(result.order);
        } catch (error) {
            showNotice(error.message, "error");
        } finally {
            button.disabled = false;
            button.innerHTML = 'Save Order &amp; Generate Receipt <span aria-hidden="true">→</span>';
        }
    }

    function startNewOrder() {
        if (state.dirty && !window.confirm("Discard this unsaved order and start a new one?")) return;
        state.customer = null;
        state.profileCustomerId = null;
        state.order = null;
        state.step = 1;
        state.dirty = false;
        $("#order-form").reset();
        $("#order-form").dataset.submissionKey = makeSubmissionKey();
        $("#order-form").hidden = false;
        $(".stepper").hidden = false;
        $("#success-panel").hidden = true;
        $("#success-panel").textContent = "";
        $("#customer-id").value = "";
        $("#customer-preview").hidden = true;
        $("#customer-results").hidden = true;
        $("#measurement-unit").value = "inches";
        $("#order-date").value = localDate();
        const delivery = new Date();
        delivery.setDate(delivery.getDate() + 14);
        $("#delivery-date").value = localDate(delivery);
        $("#stitching-charges").value = "0";
        $("#additional-charges").value = "0";
        $("#discount").value = "0";
        $("#advance-payment").value = "0";
        measurementLabels.forEach(([key]) => { $(`#measure-${key}`).value = ""; });
        $("#additional-measurements").value = "";
        $("#special-instructions").value = "";
        updateStep(1);
        setPage("new-order");
    }

    async function loadOrders() {
        try {
            const { orders } = await api("/orders");
            $("#orders-table").innerHTML = orders.length ? orders.map((order) => `
                <tr>
                    <td><span class="row-primary">${escapeHtml(order.orderNumber)}</span><span class="row-secondary">${escapeHtml(order.suitType)}</span></td>
                    <td><span class="row-primary">${escapeHtml(order.customerName)}</span><span class="row-secondary">${escapeHtml(order.phone)}</span></td>
                    <td>${escapeHtml(order.deliveryDate)}</td>
                    <td><span class="status-pill ${slug(order.status)}">${escapeHtml(order.status)}</span></td>
                    <td>${money(order.finalTotal)}</td>
                    <td><span class="status-pill ${slug(order.paymentStatus)}">${escapeHtml(order.paymentStatus)}</span></td>
                    <td><button class="table-action" type="button" data-open-order="${escapeHtml(order.orderNumber)}">View →</button></td>
                </tr>`).join("") : `<tr><td class="empty-row" colspan="7">No orders yet. Select “New Order” to create the first one.</td></tr>`;
        } catch (error) {
            $("#orders-table").innerHTML = `<tr><td class="empty-row" colspan="7">${escapeHtml(error.message)}</td></tr>`;
        }
    }

    function slug(value) {
        return String(value || "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
    }

    async function loadPayments() {
        try {
            const { payments } = await api("/payments");
            $("#payments-table").innerHTML = payments.length ? payments.map((payment) => `
                <tr><td><span class="row-primary">${escapeHtml(payment.orderNumber)}</span></td>
                    <td>${escapeHtml(payment.customerName)}</td><td>${money(payment.amount)}</td>
                    <td>${escapeHtml(payment.method)}</td><td><span class="status-pill ${slug(payment.status)}">${escapeHtml(payment.status)}</span></td>
                    <td>${escapeHtml(payment.createdAt)}</td></tr>`).join("") :
                `<tr><td class="empty-row" colspan="6">No payment records yet.</td></tr>`;
        } catch (error) {
            $("#payments-table").innerHTML = `<tr><td class="empty-row" colspan="6">${escapeHtml(error.message)}</td></tr>`;
        }
    }

    async function loadReceipts() {
        try {
            const { receipts } = await api("/receipts");
            $("#receipts-table").innerHTML = receipts.length ? receipts.map((receipt) => `
                <tr><td><span class="row-primary">${escapeHtml(receipt.receiptNumber)}</span></td>
                    <td>${escapeHtml(receipt.orderNumber)}</td><td>${escapeHtml(receipt.customerName)}</td>
                    <td>${escapeHtml(receipt.createdAt)}</td>
                    <td><button class="table-action" type="button" data-open-order="${escapeHtml(receipt.orderNumber)}">View / Print →</button></td></tr>`).join("") :
                `<tr><td class="empty-row" colspan="5">No receipts have been generated yet.</td></tr>`;
        } catch (error) {
            $("#receipts-table").innerHTML = `<tr><td class="empty-row" colspan="5">${escapeHtml(error.message)}</td></tr>`;
        }
    }

    function detailMarkup(order) {
        const measurementItems = measurementLabels.map(([key, label]) => [label, order.measurements.values[key] ? `${order.measurements.values[key]} ${order.measurements.unit}` : "—"]);
        return `<div class="receipt-document">
            <p class="eyebrow">GOLDEN STITCH &amp; FABRIC · ORDER RECEIPT</p>
            <h3>${escapeHtml(order.orderNumber)}</h3>
            <p class="row-secondary">${escapeHtml(order.receiptNumber || "")}</p>
            ${summaryGroup("Customer details", [
                ["Customer ID", order.customer.customerId], ["Name", order.customer.fullName],
                ["Phone", order.customer.phone], ["WhatsApp", order.customer.whatsapp],
                ["Address", order.customer.address, true], ["City", order.customer.city]
            ])}
            ${summaryGroup("Order & payment", [
                ["Suit type", order.suitType], ["Order date", order.orderDate],
                ["Delivery date", order.deliveryDate], ["Status", order.status],
                ["Total", money(order.finalTotal)], ["Advance", money(order.advancePayment)],
                ["Balance", money(order.remainingBalance)], ["Method", order.paymentMethod],
                ["Payment status", order.paymentStatus]
            ])}
            <div class="summary-block"><h5>Measurements · ${escapeHtml(order.measurements.unit)}</h5><div class="summary-measurements">${measurementItems.map(([label, value]) => `<div class="summary-item"><small>${escapeHtml(label)}</small><strong>${escapeHtml(value)}</strong></div>`).join("")}</div></div>
            ${summaryGroup("Additional information", [
                ["Additional measurements", order.measurements.additionalMeasurements, true],
                ["Special instructions", order.measurements.specialInstructions, true]
            ])}
            <div class="detail-controls">
                <label for="status-update">Update order status</label>
                <select id="status-update">${["Pending", "In Progress", "Ready", "Delivered", "Cancelled"].map((item) => `<option${item === order.status ? " selected" : ""}>${item}</option>`).join("")}</select>
                <button class="button button-outline" id="save-status" type="button">Save status</button>
                <button class="button button-gold" id="print-dialog-receipt" type="button">Print receipt</button>
            </div>
        </div>`;
    }

    async function openOrder(orderNumber) {
        try {
            const { order } = await api(`/orders/${encodeURIComponent(orderNumber)}`);
            $("#details-content").innerHTML = detailMarkup(order);
            const dialog = $("#details-dialog");
            dialog.showModal();
            $("#save-status").addEventListener("click", async () => {
                const button = $("#save-status");
                button.disabled = true;
                try {
                    const result = await api(`/orders/${encodeURIComponent(order.orderNumber)}/status`, {
                        method: "PATCH", body: JSON.stringify({ status: $("#status-update").value })
                    });
                    $("#details-content").innerHTML = detailMarkup(result.order);
                    showNotice(`Order ${order.orderNumber} status updated.`, "success");
                    if (state.page === "orders") loadOrders();
                } catch (error) { showNotice(error.message, "error"); }
            });
            $("#print-dialog-receipt").addEventListener("click", () => printReceipt(order));
        } catch (error) {
            showNotice(error.message, "error");
        }
    }

    function printReceipt(order) {
        const fields = (pairs) => pairs.map(([label, value]) => `
            <div class="print-field"><small>${escapeHtml(label)}</small><strong>${escapeHtml(value || "—")}</strong></div>`).join("");
        const measurements = measurementLabels.map(([key, label]) => [
            label,
            order.measurements.values[key] ? `${order.measurements.values[key]} ${order.measurements.unit}` : "—"
        ]);
        $("#print-receipt").innerHTML = `
            <main class="print-sheet">
                <p class="print-brand">GOLDEN STITCH &amp; FABRIC</p>
                <h1>Order Receipt</h1>
                <p class="print-subtitle">${escapeHtml(order.receiptNumber || `RCT-${order.orderNumber}`)} · ${escapeHtml(order.orderDate)}</p>
                <section class="print-section"><h2>Customer</h2><div class="print-grid">${fields([
                    ["Customer ID", order.customer.customerId], ["Name", order.customer.fullName],
                    ["Phone", order.customer.phone], ["WhatsApp", order.customer.whatsapp],
                    ["Address", order.customer.address], ["City", order.customer.city]
                ])}</div></section>
                <section class="print-section"><h2>Order details</h2><div class="print-grid">${fields([
                    ["Order number", order.orderNumber], ["Suit type", order.suitType],
                    ["Order date", order.orderDate], ["Delivery date", order.deliveryDate],
                    ["Order status", order.status], ["Payment method", order.paymentMethod],
                    ["Payment status", order.paymentStatus]
                ])}</div></section>
                <section class="print-section"><h2>Measurements · ${escapeHtml(order.measurements.unit)}</h2><div class="print-grid">${fields(measurements)}</div></section>
                <section class="print-section"><h2>Notes</h2><div class="print-grid">${fields([
                    ["Additional measurements", order.measurements.additionalMeasurements],
                    ["Special instructions", order.measurements.specialInstructions]
                ])}</div></section>
                <section class="print-totals">${fields([
                    ["Stitching charges", money(order.stitchingCharges)],
                    ["Additional charges", money(order.additionalCharges)],
                    ["Discount", `− ${money(order.discount)}`],
                    ["Final total", money(order.finalTotal)],
                    ["Advance payment", money(order.advancePayment)],
                    ["Remaining balance", money(order.remainingBalance)]
                ])}</section>
                <p class="print-thanks">Thank you for choosing Golden Stitch &amp; Fabric.</p>
            </main>`;
        const printArea = $("#print-receipt");
        printArea.hidden = false;
        try {
            window.print();
        } finally {
            printArea.hidden = true;
        }
    }

    function initialize() {
        buildMeasurementInputs();
        if (demoMode) $("#demo-banner").hidden = false;
        $("#today-label").textContent = new Date().toLocaleDateString(undefined, { weekday: "short", month: "short", day: "numeric", year: "numeric" });
        $("#order-form").dataset.submissionKey = makeSubmissionKey();
        $("#order-date").value = localDate();
        const delivery = new Date();
        delivery.setDate(delivery.getDate() + 14);
        $("#delivery-date").value = localDate(delivery);
        calculate();

        $$(".nav-item").forEach((button) => button.addEventListener("click", () => setPage(button.dataset.page)));
        $("#top-new-order").addEventListener("click", startNewOrder);
        $("#new-customer").addEventListener("click", () => {
            ["#customer-id", "#customer-name", "#customer-phone", "#customer-whatsapp", "#customer-address", "#customer-city"].forEach((selector) => {
                $(selector).value = "";
            });
            state.customer = null;
            state.profileCustomerId = null;
            state.dirty = true;
            $("#customer-preview").hidden = true;
            $("#customer-results").hidden = true;
            $("#customer-search").value = "";
            $("#customer-name").focus();
        });
        $("#save-customer").addEventListener("click", handleSaveCustomer);
        $("#customer-search").addEventListener("input", (event) => {
            window.clearTimeout(state.searchTimer);
            state.searchTimer = window.setTimeout(() => searchCustomers(event.target.value), 180);
        });
        $("#customer-results").addEventListener("click", (event) => {
            const option = event.target.closest("[data-customer-index]");
            if (!option) return;
            const customer = $("#customer-results")._customers?.[Number(option.dataset.customerIndex)];
            if (customer) fillCustomer(customer);
        });
        document.addEventListener("click", (event) => {
            if (!event.target.closest(".search-panel")) $("#customer-results").hidden = true;
        });
        $$("#customer-name, #customer-phone, #customer-whatsapp, #customer-address, #customer-city").forEach((input) => {
            input.addEventListener("input", () => {
                state.dirty = true;
                if (state.customer) {
                    state.customer = formCustomer();
                    renderCustomerPreview(state.customer);
                }
            });
        });
        $$("[data-next]").forEach((button) => button.addEventListener("click", () => nextStep(Number(button.dataset.next))));
        $$("[data-back]").forEach((button) => button.addEventListener("click", () => updateStep(Number(button.dataset.back))));
        $("#reset-measurements").addEventListener("click", resetMeasurements);
        $("#cancel-order").addEventListener("click", () => setPage("orders"));
        $("#save-order").addEventListener("click", saveOrder);
        $("#refresh-orders").addEventListener("click", loadOrders);
        $("#orders-table").addEventListener("click", (event) => {
            const button = event.target.closest("[data-open-order]");
            if (button) openOrder(button.dataset.openOrder);
        });
        $("#receipts-table").addEventListener("click", (event) => {
            const button = event.target.closest("[data-open-order]");
            if (button) openOrder(button.dataset.openOrder);
        });
        $("#close-details").addEventListener("click", () => $("#details-dialog").close());
        $("#details-dialog").addEventListener("click", (event) => {
            if (event.target === $("#details-dialog")) $("#details-dialog").close();
        });
        $("#order-form").addEventListener("input", (event) => {
            if (!event.target.closest("#customer-search")) state.dirty = true;
            if (event.target.matches("#stitching-charges, #additional-charges, #discount, #advance-payment")) calculate();
            if (state.step === 3) updateSummary();
        });
        $("#order-form").addEventListener("change", () => {
            state.dirty = true;
            if (state.step === 3) updateSummary();
        });
        $("#measurement-fields").addEventListener("input", () => { state.dirty = true; });
        loadOrders();
    }

    initialize();
})();
