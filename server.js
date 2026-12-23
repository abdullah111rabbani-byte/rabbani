/**
 * Optional zero-dependency local server for testing the portfolio AND
 * the modular AI Chatbot backend (`/api/chat`).
 *
 * Run:
 *   node server.js
 *
 * Then open http://localhost:3000 in your browser.
 * Note: The portfolio and built-in knowledge-base chatbot work even
 * without running this server (just open index.html directly).
 */

const fs = require("fs");
const path = require("path");
const http = require("http");
const chatHandler = require("./api/chat");
let tailorHandler;

// Lightweight .env loader (no external dependency required)
function loadEnvFile() {
    const envPath = path.join(__dirname, ".env");
    if (!fs.existsSync(envPath)) return;
    const lines = fs.readFileSync(envPath, "utf8").split(/\r?\n/);
    for (const line of lines) {
        const trimmed = line.trim();
        if (!trimmed || trimmed.startsWith("#")) continue;
        const eqIdx = trimmed.indexOf("=");
        if (eqIdx === -1) continue;
        const key = trimmed.slice(0, eqIdx).trim();
        let value = trimmed.slice(eqIdx + 1).trim();
        if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) {
            value = value.slice(1, -1);
        }
        if (!(key in process.env)) {
            process.env[key] = value;
        }
    }
}

loadEnvFile();

const PORT = Number(process.env.PORT) || 3000;
const PUBLIC_ROOT = path.resolve(__dirname);

const MIME_TYPES = {
    ".html": "text/html; charset=utf-8",
    ".css": "text/css; charset=utf-8",
    ".js": "application/javascript; charset=utf-8",
    ".json": "application/json; charset=utf-8",
    ".jpg": "image/jpeg",
    ".jpeg": "image/jpeg",
    ".png": "image/png",
    ".svg": "image/svg+xml",
    ".webp": "image/webp",
    ".ico": "image/x-icon"
};

const BLOCKED_PREFIXES = ["/api/", "/server.js", "/.env", "/."];

function serveStatic(req, res, pathname) {
    const safePath = pathname === "/" ? "/index.html" : pathname.endsWith("/") ? `${pathname}index.html` : pathname;
    const decoded = decodeURIComponent(safePath);
    if (BLOCKED_PREFIXES.some((prefix) => decoded.startsWith(prefix))) {
        res.writeHead(403, { "Content-Type": "text/plain; charset=utf-8" });
        return res.end("Forbidden");
    }

    const filePath = path.resolve(PUBLIC_ROOT, `.${decoded}`);
    if (!filePath.startsWith(PUBLIC_ROOT + path.sep) && filePath !== path.join(PUBLIC_ROOT, "index.html")) {
        res.writeHead(403, { "Content-Type": "text/plain; charset=utf-8" });
        return res.end("Forbidden");
    }

    fs.stat(filePath, (err, stats) => {
        if (err || !stats.isFile()) {
            res.writeHead(404, { "Content-Type": "text/plain; charset=utf-8" });
            return res.end("Not Found");
        }
        const ext = path.extname(filePath).toLowerCase();
        const contentType = MIME_TYPES[ext] || "application/octet-stream";
        res.writeHead(200, {
            "Content-Type": contentType,
            "X-Content-Type-Options": "nosniff"
        });
        fs.createReadStream(filePath).pipe(res);
    });
}

const server = http.createServer((req, res) => {
    const parsedUrl = new URL(req.url || "/", `http://${req.headers.host || "localhost"}`);
    if (parsedUrl.pathname === "/api/chat") {
        return chatHandler(req, res);
    }
    if (parsedUrl.pathname.startsWith("/api/tailor/")) {
        tailorHandler = tailorHandler || require("./api/tailor");
        return tailorHandler(req, res);
    }
    return serveStatic(req, res, parsedUrl.pathname);
});

if (require.main === module) {
    server.listen(PORT, "127.0.0.1", () => {
        const provider = process.env.GEMINI_API_KEY
            ? "Gemini API configured"
            : process.env.OPENAI_API_KEY
                ? "OpenAI API configured"
                : "Knowledge-Base Fallback Mode (no API key set)";
        console.log(`Portfolio server running at http://localhost:${PORT} [${provider}]`);
    });
}

module.exports = server;
