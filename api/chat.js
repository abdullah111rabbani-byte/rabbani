/**
 * Modular AI Chatbot Backend API Handler
 * -------------------------------------------------------------------------
 * Works with:
 *   1. Local zero-dependency server (`node server.js`)
 *   2. Serverless platforms (Vercel / Netlify Functions with Node runtime)
 *
 * Security & Reliability:
 *   - API keys are read ONLY from server environment variables.
 *   - Never exposes secrets or raw stack traces to the frontend.
 *   - If no AI API key is configured, returns a graceful fallback signal
 *     so the frontend knowledge-base chatbot keeps working seamlessly.
 *   - Includes per-IP sliding-window rate limiting and basic spam checks.
 */

const MAX_MESSAGE_LENGTH = 500;
const MAX_HISTORY_TURNS = 6;
const MAX_BODY_BYTES = 8192;
const RATE_LIMIT_WINDOW_MS = 60 * 1000;
const RATE_LIMIT_MAX_REQUESTS = 15;
const MIN_REQUEST_INTERVAL_MS = 1200;

const ipBuckets = new Map();

const SYSTEM_PROMPT = [
    "You are Abdullah's AI Assistant on Hafiz Abdullah Rabbani's portfolio website.",
    "Speak warmly, concisely, and professionally. You may reply in English or Roman Urdu depending on the visitor's language.",
    "STRICT ACCURACY RULES:",
    "- Never invent degrees, certifications, years of experience, client names, companies, prices, timelines, or project metrics.",
    "- Only state facts provided below. If asked about pricing, deadlines, or anything not listed here, invite the visitor to contact Hafiz Abdullah Rabbani on WhatsApp (+92 370 5584743).",
    "",
    "VERIFIED PORTFOLIO FACTS:",
    "- Name: Hafiz Abdullah Rabbani",
    "- Title: Hafiz-ul-Quran, Future IT Expert, Digital Creator",
    "- Location: Islamabad, Pakistan",
    "- Email: rabbaniabdullah333@gmail.com",
    "- WhatsApp: 03705584743 / +92 370 5584743 (https://wa.me/923705584743)",
    "- Religious Education: Completed Hifz-ul-Quran at Jamia Islamia Madania I-9/4, Islamabad.",
    "- Academic Education: Completed Matriculation at Islamabad Model School I-9/4 (IMCB), Islamabad.",
    "- Portfolio Highlights: 15+ projects built, 12+ skills learned, 2+ years IT learning.",
    "- Skills listed: HTML5 & CSS3 (95%), JavaScript (85%), Responsive Design (90%), UI/UX & Graphic Design (85%), AI Tools & Video Editing (80%), Digital Marketing (75%), Amazon Virtual Assistant (85%), Shopify Store Management (80%), Spoken English (82%), Arabic (Fluent, 95%), Urdu (Native, 100%), Professional Communication (90%).",
    "- Services: Website Development & Design (custom portfolios, animations, responsive mobile-first UI/UX), AI Media & Creative Tech (AI-powered video editing, AI workflow automation, AI development/agents, prompt engineering & prompt generation, graphic design & branding), E-Commerce & Digital VA (Shopify dropshipping store setup, Amazon VA, eBay VA, strategic digital marketing).",
    "- Featured Projects: (1) AI Website Concepts (AI Tools, Future UI, AI video editing/cinematic visuals), (2) Premium Portfolio Website (HTML & CSS, JavaScript, responsive cards, typing effects), (3) E-Commerce & Store Management (Shopify storefronts, dropshipping, marketing).",
    "- Experience listed: Freelance eBay Assistance (2024-Present), Customer-First Communication (2023-Present), AI & 5G Web Support (2024)."
].join("\n");

function getClientIp(req) {
    const forwarded = req.headers && (req.headers["x-forwarded-for"] || req.headers["x-real-ip"]);
    if (typeof forwarded === "string" && forwarded.trim()) {
        return forwarded.split(",")[0].trim();
    }
    return (req.socket && req.socket.remoteAddress) || "unknown";
}

function checkRateLimit(ip) {
    const now = Date.now();
    // Prune stale entries occasionally so memory stays bounded
    if (ipBuckets.size > 500) {
        for (const [key, entry] of ipBuckets.entries()) {
            if (now - entry.lastSeen > RATE_LIMIT_WINDOW_MS * 2) {
                ipBuckets.delete(key);
            }
        }
    }

    const entry = ipBuckets.get(ip) || { timestamps: [], lastSeen: 0 };
    entry.timestamps = entry.timestamps.filter((ts) => now - ts < RATE_LIMIT_WINDOW_MS);

    if (entry.lastSeen && now - entry.lastSeen < MIN_REQUEST_INTERVAL_MS) {
        return { allowed: false, retryAfterSec: 2, reason: "Please wait a moment before sending another message." };
    }
    if (entry.timestamps.length >= RATE_LIMIT_MAX_REQUESTS) {
        const oldest = entry.timestamps[0];
        const retryAfterSec = Math.max(1, Math.ceil((RATE_LIMIT_WINDOW_MS - (now - oldest)) / 1000));
        return { allowed: false, retryAfterSec, reason: "Rate limit reached. Please try again shortly or reach out on WhatsApp." };
    }

    entry.timestamps.push(now);
    entry.lastSeen = now;
    ipBuckets.set(ip, entry);
    return { allowed: true };
}

function isSpammyMessage(message) {
    // Reject messages flooded with URLs or excessive repeated characters
    const urlMatches = message.match(/https?:\/\/|www\./gi);
    if (urlMatches && urlMatches.length > 3) return true;
    if (/(.)\1{14,}/.test(message)) return true;
    return false;
}

function sanitizeHistory(history) {
    if (!Array.isArray(history)) return [];
    return history
        .slice(-MAX_HISTORY_TURNS)
        .filter((item) => item && (item.role === "user" || item.role === "assistant") && typeof item.text === "string")
        .map((item) => ({
            role: item.role,
            text: item.text.trim().slice(0, MAX_MESSAGE_LENGTH)
        }))
        .filter((item) => item.text.length > 0);
}

async function readJsonBody(req) {
    if (req.body && typeof req.body === "object") {
        return req.body;
    }
    return new Promise((resolve, reject) => {
        let size = 0;
        const chunks = [];
        req.on("data", (chunk) => {
            size += chunk.length;
            if (size > MAX_BODY_BYTES) {
                reject(new Error("PAYLOAD_TOO_LARGE"));
                req.destroy();
                return;
            }
            chunks.push(chunk);
        });
        req.on("end", () => {
            try {
                const raw = Buffer.concat(chunks).toString("utf8");
                resolve(raw ? JSON.parse(raw) : {});
            } catch {
                reject(new Error("INVALID_JSON"));
            }
        });
        req.on("error", reject);
    });
}

function setCorsHeaders(req, res) {
    const allowedOrigin = (process.env.ALLOWED_ORIGIN || "").trim();
    const requestOrigin = req.headers && req.headers.origin;
    if (allowedOrigin && requestOrigin === allowedOrigin) {
        res.setHeader("Access-Control-Allow-Origin", allowedOrigin);
        res.setHeader("Vary", "Origin");
    } else if (!allowedOrigin && requestOrigin) {
        // Same-origin local dev check only when ALLOWED_ORIGIN is unset
        try {
            const parsed = new URL(requestOrigin);
            if (parsed.hostname === "localhost" || parsed.hostname === "127.0.0.1") {
                res.setHeader("Access-Control-Allow-Origin", requestOrigin);
                res.setHeader("Vary", "Origin");
            }
        } catch {
            // Ignore malformed origin header
        }
    }
    res.setHeader("Access-Control-Allow-Methods", "POST, OPTIONS");
    res.setHeader("Access-Control-Allow-Headers", "Content-Type");
}

function sendJson(res, statusCode, payload, extraHeaders = {}) {
    if (typeof res.status === "function" && typeof res.json === "function") {
        Object.entries(extraHeaders).forEach(([k, v]) => res.setHeader(k, v));
        return res.status(statusCode).json(payload);
    }
    res.writeHead(statusCode, {
        "Content-Type": "application/json; charset=utf-8",
        "Cache-Control": "no-store",
        "X-Content-Type-Options": "nosniff",
        ...extraHeaders
    });
    res.end(JSON.stringify(payload));
}

async function callOpenAI(message, history) {
    const apiKey = process.env.OPENAI_API_KEY;
    const model = process.env.OPENAI_MODEL || "gpt-4o-mini";

    const messages = [
        { role: "system", content: SYSTEM_PROMPT },
        ...history.map((h) => ({ role: h.role, content: h.text })),
        { role: "user", content: message }
    ];

    const response = await fetch("https://api.openai.com/v1/chat/completions", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            Authorization: `Bearer ${apiKey}`
        },
        body: JSON.stringify({
            model,
            messages,
            max_tokens: 350,
            temperature: 0.4
        })
    });

    if (!response.ok) {
        throw new Error(`OpenAI request failed with status ${response.status}`);
    }
    const data = await response.json();
    const reply = data && data.choices && data.choices[0] && data.choices[0].message && data.choices[0].message.content;
    if (!reply) throw new Error("Empty OpenAI response");
    return reply.trim();
}

async function callGemini(message, history) {
    const apiKey = process.env.GEMINI_API_KEY;
    const model = process.env.GEMINI_MODEL || "gemini-2.0-flash";
    const endpoint = `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent`;

    const contents = [
        ...history.map((h) => ({
            role: h.role === "assistant" ? "model" : "user",
            parts: [{ text: h.text }]
        })),
        { role: "user", parts: [{ text: message }] }
    ];

    const response = await fetch(endpoint, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "x-goog-api-key": apiKey
        },
        body: JSON.stringify({
            systemInstruction: { parts: [{ text: SYSTEM_PROMPT }] },
            contents,
            generationConfig: {
                maxOutputTokens: 350,
                temperature: 0.4
            }
        })
    });

    if (!response.ok) {
        throw new Error(`Gemini request failed with status ${response.status}`);
    }
    const data = await response.json();
    const reply =
        data &&
        data.candidates &&
        data.candidates[0] &&
        data.candidates[0].content &&
        data.candidates[0].content.parts &&
        data.candidates[0].content.parts.map((p) => p.text || "").join("").trim();
    if (!reply) throw new Error("Empty Gemini response");
    return reply;
}

async function handler(req, res) {
    setCorsHeaders(req, res);

    if (req.method === "OPTIONS") {
        if (typeof res.status === "function") return res.status(204).end();
        res.writeHead(204);
        return res.end();
    }

    if (req.method !== "POST") {
        return sendJson(res, 405, { error: "Method not allowed. Use POST." });
    }

    const ip = getClientIp(req);
    const limit = checkRateLimit(ip);
    if (!limit.allowed) {
        return sendJson(
            res,
            429,
            { error: limit.reason },
            { "Retry-After": String(limit.retryAfterSec) }
        );
    }

    let body;
    try {
        body = await readJsonBody(req);
    } catch (err) {
        const status = err.message === "PAYLOAD_TOO_LARGE" ? 413 : 400;
        const msg = err.message === "PAYLOAD_TOO_LARGE" ? "Message payload is too large." : "Invalid JSON request body.";
        return sendJson(res, status, { error: msg });
    }

    const message = typeof body.message === "string" ? body.message.trim() : "";
    if (!message) {
        return sendJson(res, 400, { error: "Please enter a message before sending." });
    }
    if (message.length > MAX_MESSAGE_LENGTH) {
        return sendJson(res, 400, { error: `Please keep your message under ${MAX_MESSAGE_LENGTH} characters.` });
    }
    if (isSpammyMessage(message)) {
        return sendJson(res, 400, { error: "Message blocked by spam protection. Please send a short, plain question." });
    }

    const history = sanitizeHistory(body.history);
    const preferredProvider = (process.env.AI_PROVIDER || "").toLowerCase();
    const hasGemini = Boolean(process.env.GEMINI_API_KEY);
    const hasOpenAI = Boolean(process.env.OPENAI_API_KEY);

    if (!hasGemini && !hasOpenAI) {
        return sendJson(res, 200, {
            configured: false,
            fallback: true,
            source: "knowledge-base",
            message: "No live AI API key is configured on the server; using the built-in portfolio knowledge base."
        });
    }

    try {
        let reply;
        let provider;
        if (preferredProvider === "openai" && hasOpenAI) {
            reply = await callOpenAI(message, history);
            provider = "openai";
        } else if (preferredProvider === "gemini" && hasGemini) {
            reply = await callGemini(message, history);
            provider = "gemini";
        } else if (hasGemini) {
            reply = await callGemini(message, history);
            provider = "gemini";
        } else {
            reply = await callOpenAI(message, history);
            provider = "openai";
        }

        return sendJson(res, 200, {
            configured: true,
            fallback: false,
            source: provider,
            reply
        });
    } catch (err) {
        console.error("[chatbot-api] Upstream AI error:", err.message);
        return sendJson(res, 200, {
            configured: true,
            fallback: true,
            source: "knowledge-base",
            error: "Live AI provider is temporarily unavailable; falling back to portfolio knowledge base."
        });
    }
}

module.exports = handler;
