/**
 * Hafiz Abdullah Rabbani — Portfolio AI Chatbot Engine
 * -------------------------------------------------------------------------
 * Features:
 *   - Works 100% locally via a comprehensive, verified portfolio knowledge base
 *     with NO paid API required.
 *   - Modular backend adapter ready for `/api/chat` (see `api/chat.js` and `server.js`).
 *   - Never stores or exposes API keys in frontend JavaScript.
 *   - Full accessibility, XSS-safe DOM rendering, input validation, rate limiting,
 *     sessionStorage persistence, minimize/maximize/close controls, typing animation,
 *     timestamps, and direct WhatsApp escalation.
 */

(function () {
    "use strict";

    // =====================================================================
    // Modular Configuration (toggle `apiEnabled: true` when deploying backend)
    // =====================================================================
    const CHATBOT_CONFIG = Object.freeze({
        apiEnabled: false,
        apiEndpoint: "/api/chat",
        requestTimeoutMs: 10000,
        maxMessageLength: 500,
        minSendIntervalMs: 900,
        maxMessagesPerMinute: 18,
        typingDelayMinMs: 420,
        typingDelayMaxMs: 820,
        storageKey: "abdullah_portfolio_chat_v1",
        stateKey: "abdullah_portfolio_chat_ui_v1",
        whatsappNumber: "923705584743",
        whatsappDisplay: "03705584743",
        whatsappIntlDisplay: "+92 370 5584743",
        whatsappGreeting:
            "Assalam-o-Alaikum Abdullah! I visited your portfolio website and would like to discuss your services.",
        email: "rabbaniabdullah333@gmail.com",
        welcomeMessage:
            "Assalam-o-Alaikum! Welcome to Hafiz Abdullah Rabbani's Portfolio. I'm Abdullah's AI Assistant. How can I help you today?"
    });

    function buildWhatsAppUrl(customText) {
        const text = customText || CHATBOT_CONFIG.whatsappGreeting;
        return `https://wa.me/${CHATBOT_CONFIG.whatsappNumber}?text=${encodeURIComponent(text)}`;
    }

    // Expose read-only config reference for debugging/integration checks
    window.AbdullahChatbotConfig = CHATBOT_CONFIG;

    // =====================================================================
    // Verified Portfolio Knowledge Base (No invented claims or credentials)
    // =====================================================================
    const KNOWLEDGE_BASE = [
        {
            id: "about",
            label: "About Abdullah",
            keywords: [
                "about", "who is", "introduce", "introduction", "abdullah", "rabbani",
                "profile", "bio", "tell me about", "yourself", "who are you", "kon ho",
                "aap kon", "kaun", "taaruf", "background"
            ],
            priority: 10,
            text:
                "Hafiz Abdullah Rabbani is a Hafiz-ul-Quran, Future IT Expert, and Digital Creator based in Islamabad, Pakistan.\n\n" +
                "Combining a strong Islamic and academic foundation with modern technology, he focuses on web development, AI-assisted workflows, prompt engineering, digital marketing, and e-commerce Virtual Assistant services.\n\n" +
                "Portfolio highlights:\n" +
                "• Hafiz-ul-Quran & Matriculation graduate\n" +
                "• 15+ projects built & 12+ skills learned\n" +
                "• 2+ years of IT learning\n" +
                "• Human-first communication in Urdu, Arabic, and English",
            whatsapp: false,
            followUps: ["skills", "education", "projects"]
        },
        {
            id: "education",
            label: "Education & Hifz-ul-Quran",
            keywords: [
                "education", "hifz", "hafiz", "quran", "school", "matric", "imcb",
                "jamia", "madania", "islamia", "study", "studied", "qualification",
                "academic", "religious", "madrasa", "taleem", "parhai", "degree", "college"
            ],
            priority: 12,
            text:
                "Here is Hafiz Abdullah Rabbani's verified education background:\n\n" +
                "• Hifz-ul-Quran — Completed successfully at Jamia Islamia Madania, I-9/4, Islamabad.\n" +
                "• Matriculation — Completed successfully at Islamabad Model School I-9/4 (IMCB), Islamabad, Pakistan.\n\n" +
                "Alongside his formal and religious education, he has spent 2+ years actively learning modern IT, web development, AI tools, and e-commerce.",
            whatsapp: false,
            followUps: ["about", "languages", "skills"]
        },
        {
            id: "skills",
            label: "My Skills",
            keywords: [
                "skill", "skills", "expertise", "ability", "abilities", "what can",
                "services", "service", "offer", "provide", "do you do", "maharat",
                "kaam", "kya karte", "tech stack", "stack"
            ],
            priority: 9,
            text:
                "Here are the professional skills and services listed on Hafiz Abdullah Rabbani's portfolio:\n\n" +
                "• Web Development & Design: HTML5 & CSS3 (95%), JavaScript (85%), Responsive Design (90%), UI/UX & Graphic Design (85%)\n" +
                "• AI & Creative Tech: AI Tools & Video Editing (80%), AI Agents & Workflows, Prompt Engineering & Prompt Generation, Digital Marketing (75%)\n" +
                "• E-Commerce & VA: Amazon Virtual Assistant (85%), Shopify Store Management (80%), eBay Virtual Assistant\n" +
                "• Languages & Communication: Urdu (Native, 100%), Arabic (Fluent, 95%), Professional Communication (90%), Spoken English (82%)",
            whatsapp: true,
            whatsappLabel: "Discuss a Service on WhatsApp",
            followUps: ["web", "ai", "ecommerce"]
        },
        {
            id: "web",
            label: "Website Development",
            keywords: [
                "website", "web dev", "web development", "web design", "frontend",
                "html", "css", "javascript", "js", "responsive", "portfolio website",
                "landing page", "ui", "ux", "site", "web"
            ],
            priority: 12,
            text:
                "Website Development & Design Services:\n\n" +
                "• Custom, high-end portfolio and business websites\n" +
                "• Responsive, mobile-first UI/UX layouts\n" +
                "• Modern animations, transitions, and glassmorphism aesthetics\n" +
                "• Core technologies listed: HTML5, CSS3, JavaScript, and responsive design\n\n" +
                "If you'd like to discuss a website idea or custom requirements, feel free to message Abdullah directly on WhatsApp.",
            whatsapp: true,
            whatsappLabel: "Request Website Details on WhatsApp",
            followUps: ["projects", "design", "whatsapp"]
        },
        {
            id: "ai",
            label: "AI & Prompt Engineering",
            keywords: [
                "ai", "artificial intelligence", "agent", "agents", "ai agent",
                "chatbot", "automation", "workflow", "prompt", "prompt engineering",
                "prompt generation", "prompts", "llm", "chatgpt", "gemini", "ai development",
                "ai tool", "ai tools", "5g"
            ],
            priority: 13,
            text:
                "AI Development, Agents & Prompt Engineering:\n\n" +
                "• AI tools & workflow automation for modern digital delivery\n" +
                "• AI development concepts and AI assistant / agent integrations (like this portfolio chatbot)\n" +
                "• Prompt Engineering & Prompt Generation for clearer, more effective AI outputs\n" +
                "• AI-powered creative media and 5G-ready mobile-first web support\n\n" +
                "Reach out on WhatsApp to talk through your specific AI workflow or prompt needs.",
            whatsapp: true,
            whatsappLabel: "Discuss AI & Prompts on WhatsApp",
            followUps: ["projects", "design", "web"]
        },
        {
            id: "ecommerce",
            label: "E-Commerce & Shopify",
            keywords: [
                "ecommerce", "e-commerce", "shopify", "store", "dropshipping",
                "shop", "online store", "storefront", "store setup", "product listing",
                "shopify store"
            ],
            priority: 12,
            text:
                "E-Commerce & Shopify Services:\n\n" +
                "• Shopify storefront & dropshipping store setup\n" +
                "• Store management focused on speed, clean layout, and conversions\n" +
                "• Product descriptions, listing optimization, and order support\n\n" +
                "Send a message on WhatsApp to discuss your Shopify store setup or management goals.",
            whatsapp: true,
            whatsappLabel: "Discuss Shopify Store on WhatsApp",
            followUps: ["amazon_ebay", "marketing", "projects"]
        },
        {
            id: "amazon_ebay",
            label: "Amazon & eBay Virtual Assistant",
            keywords: [
                "amazon", "ebay", "virtual assistant", "va", "seller", "listing",
                "listings", "order", "orders", "tracking", "buyer", "buyers",
                "amazon va", "ebay va", "marketplace", "fba"
            ],
            priority: 13,
            text:
                "Amazon & eBay Virtual Assistant (VA) Services:\n\n" +
                "• Amazon Virtual Assistant support (listed skill: 85%)\n" +
                "• eBay Virtual Assistant & seller support (Freelance eBay Assistance, 2024–Present)\n" +
                "• Listing creation, product description optimization, order management, buyer messaging, and fast order tracking follow-up\n\n" +
                "Need dependable VA support for your Amazon or eBay store? Contact Abdullah on WhatsApp.",
            whatsapp: true,
            whatsappLabel: "Contact for VA Services",
            followUps: ["ecommerce", "experience", "whatsapp"]
        },
        {
            id: "marketing",
            label: "Digital Marketing",
            keywords: [
                "digital marketing", "marketing", "promotion", "promote", "grow",
                "growth", "social media", "brand", "advertising", "ads", "seo",
                "online marketing", "strategy", "strategic"
            ],
            priority: 12,
            text:
                "Digital Marketing Services:\n\n" +
                "• Strategic digital marketing support (listed skill: 75%)\n" +
                "• Promoting e-commerce stores, portfolios, and creative digital brands\n" +
                "• Pairing clean visual branding with customer-first communication to support conversions\n\n" +
                "For a tailored plan based on your business or store, connect with Abdullah on WhatsApp.",
            whatsapp: true,
            whatsappLabel: "Chat About Marketing on WhatsApp",
            followUps: ["ecommerce", "design", "whatsapp"]
        },
        {
            id: "design",
            label: "Graphic Design & Video Editing",
            keywords: [
                "graphic", "graphics", "design", "logo", "branding", "video",
                "editing", "video editing", "cinematic", "motion", "vfx", "visual",
                "media", "creative", "reels", "youtube", "poster", "thumbnail"
            ],
            priority: 12,
            text:
                "Graphic Design & Video Editing:\n\n" +
                "• UI/UX & Graphic Design (listed skill: 85%) — clean branding, layouts, and modern visual aesthetics\n" +
                "• AI Tools & Video Editing (listed skill: 80%) — AI-powered cinematic video editing, transitions, motion graphics, and visual storytelling\n\n" +
                "Want to discuss a video edit or graphic design project? Reach out directly on WhatsApp.",
            whatsapp: true,
            whatsappLabel: "Ask About Design / Video",
            followUps: ["projects", "ai", "whatsapp"]
        },
        {
            id: "projects",
            label: "My Projects",
            keywords: [
                "project", "projects", "portfolio", "work", "built", "showcase",
                "sample", "samples", "demo", "technologies", "case study", "kaam dikhao"
            ],
            priority: 11,
            text:
                "Featured Projects on This Portfolio:\n\n" +
                "1. AI Website Concepts — Futuristic video editing concepts & cinematic visuals with glassmorphism styling (Tags: AI Tools, Future UI).\n" +
                "2. Premium Portfolio Website — Modern developer portfolio featuring centered avatar, responsive cards, smooth animations, and dynamic typing effects (Tech: HTML5, CSS3, JavaScript).\n" +
                "3. E-Commerce & Store Management — Custom Shopify storefronts optimized for dropshipping, conversions, and speed (Focus: Shopify, Marketing).\n\n" +
                "Scroll to the Projects section and click 'View Details' on any card to explore more.",
            whatsapp: true,
            whatsappLabel: "Ask About a Project on WhatsApp",
            followUps: ["web", "ai", "ecommerce"]
        },
        {
            id: "experience",
            label: "Experience",
            keywords: [
                "experience", "history", "timeline", "years", "worked", "previous",
                "background", "career", "freelance", "2023", "2024", "present"
            ],
            priority: 10,
            text:
                "Experience & Growth listed on the portfolio:\n\n" +
                "• Freelance eBay Assistance (2024 – Present) — Listing setup, buyer Q&A, order management, and customer-first store support.\n" +
                "• Customer-First Communication (2023 – Present) — Warm spoken English communication and clear client updates.\n" +
                "• AI & 5G Web Support (2024) — AI-friendly content and fast, mobile-first layouts.\n\n" +
                "Plus 2+ years of ongoing IT learning across web, AI, and e-commerce.",
            whatsapp: false,
            followUps: ["feedback", "amazon_ebay", "about"]
        },
        {
            id: "languages",
            label: "Languages & Communication",
            keywords: [
                "language", "languages", "english", "arabic", "urdu", "speak",
                "spoken", "communication", "fluent", "zaban"
            ],
            priority: 11,
            text:
                "Languages & Communication listed on the portfolio:\n\n" +
                "• Urdu — Native (100%)\n" +
                "• Arabic — Fluent (95%)\n" +
                "• Professional Communication — 90%\n" +
                "• Spoken English — 82%\n\n" +
                "This enables friendly, clear, human-first communication with clients.",
            whatsapp: false,
            followUps: ["about", "whatsapp"]
        },
        {
            id: "feedback",
            label: "Client Feedback",
            keywords: [
                "review", "reviews", "feedback", "testimonial", "testimonials",
                "rating", "stars", "client", "clients", "trust"
            ],
            priority: 10,
            text:
                "The Feedback section showcases client testimonials across eBay VA assistance, spoken English communication, AI/5G web support, Amazon customer support, and Shopify store setup — highlighting clear communication, timely delivery, and smooth collaboration.\n\n" +
                "Scroll to the Feedback section on this page to read them directly.",
            whatsapp: false,
            followUps: ["projects", "whatsapp"]
        },
        {
            id: "location",
            label: "Location",
            keywords: [
                "location", "where", "city", "country", "pakistan", "islamabad",
                "address", "from", "kahan"
            ],
            priority: 10,
            text:
                "Hafiz Abdullah Rabbani is based in Islamabad, Pakistan, and supports digital projects and e-commerce clients remotely via WhatsApp and email.",
            whatsapp: false,
            followUps: ["whatsapp", "about"]
        },
        {
            id: "pricing",
            label: "Pricing & Hiring",
            keywords: [
                "price", "pricing", "cost", "rate", "rates", "budget", "charge",
                "charges", "fee", "fees", "hire", "book", "quote", "order",
                "available", "availability", "timeline", "deadline", "kitne", "paise", "qeemat"
            ],
            priority: 12,
            text:
                "Project pricing and timelines aren't fixed publicly here because they depend on your exact scope and requirements.\n\n" +
                "Please message Hafiz Abdullah Rabbani directly on WhatsApp (+92 370 5584743) or email rabbaniabdullah333@gmail.com to share your project details and get an accurate reply.",
            whatsapp: true,
            whatsappLabel: "Get a Quote on WhatsApp",
            followUps: ["skills", "web", "ecommerce"]
        },
        {
            id: "whatsapp",
            label: "Contact on WhatsApp",
            keywords: [
                "contact", "whatsapp", "phone", "number", "call", "email", "mail",
                "reach", "connect", "talk", "chat", "message", "rabta", "contact me",
                "gmail", "03705584743", "923705584743"
            ],
            priority: 14,
            text:
                "You can contact Hafiz Abdullah Rabbani directly using these official details:\n\n" +
                "• WhatsApp (Local): 03705584743\n" +
                "• WhatsApp (International): +92 370 5584743\n" +
                "• Email: rabbaniabdullah333@gmail.com\n" +
                "• Location: Islamabad, Pakistan\n\n" +
                "Tap the button below to open WhatsApp with a prefilled greeting.",
            whatsapp: true,
            whatsappLabel: "Open WhatsApp Chat",
            followUps: ["about", "skills", "projects"]
        },
        {
            id: "greeting",
            label: "Greeting",
            keywords: [
                "assalam", "assalam-o-alaikum", "salam", "aoa", "hello", "hi",
                "hey", "good morning", "good evening", "good afternoon", "salaam",
                "walaikum"
            ],
            priority: 6,
            text:
                "Wa-Alaikum-Assalam! Great to hear from you. I'm Abdullah's AI Assistant — ask me about his Hifz-ul-Quran & education background, skills, web development, AI & prompt engineering, e-commerce/VA services, projects, or contact details.",
            whatsapp: false,
            followUps: ["about", "skills", "projects"]
        },
        {
            id: "thanks",
            label: "Thanks",
            keywords: [
                "thank", "thanks", "thank you", "thx", "shukriya", "jazakallah",
                "bye", "goodbye", "allah hafiz", "ok", "okay", "great", "awesome", "nice"
            ],
            priority: 5,
            text:
                "You're very welcome! If you ever need personal assistance or want to discuss a project, Abdullah is just one click away on WhatsApp (+92 370 5584743). JazakAllah Khair for visiting!",
            whatsapp: true,
            whatsappLabel: "Message on WhatsApp",
            followUps: []
        }
    ];

    const QUICK_ACTION_PROMPTS = {
        about: "Tell me about Hafiz Abdullah Rabbani.",
        skills: "What are Abdullah's skills and services?",
        projects: "Show me Abdullah's featured projects.",
        web: "Tell me about Website Development services.",
        ai: "Tell me about AI & Prompt Engineering.",
        marketing: "Tell me about Digital Marketing services.",
        whatsapp: "How can I contact Abdullah on WhatsApp?"
    };

    const KB_BY_ID = Object.create(null);
    KNOWLEDGE_BASE.forEach((entry) => {
        KB_BY_ID[entry.id] = entry;
    });

    // =====================================================================
    // Matching Engine (Knowledge-Base NLP Fallback)
    // =====================================================================
    function normalizeText(str) {
        return str
            .toLowerCase()
            .replace(/[^\w\s-]/g, " ")
            .replace(/\s+/g, " ")
            .trim();
    }

    function matchKnowledgeBase(rawQuery) {
        const q = normalizeText(rawQuery);
        if (!q) return null;

        let bestEntry = null;
        let bestScore = 0;

        for (const entry of KNOWLEDGE_BASE) {
            let score = 0;
            for (const kw of entry.keywords) {
                const kwNorm = normalizeText(kw);
                if (!kwNorm) continue;

                // Exact phrase match gets strong score
                if (q === kwNorm) {
                    score += 30 + entry.priority;
                } else if (kwNorm.includes(" ")) {
                    if (q.includes(kwNorm)) {
                        score += 18 + kwNorm.split(" ").length * 2;
                    }
                } else {
                    const wordRegex = new RegExp(`\\b${kwNorm.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}\\b`, "i");
                    if (wordRegex.test(q)) {
                        score += 12;
                    } else if (kwNorm.length >= 4 && q.includes(kwNorm)) {
                        score += 5;
                    }
                }
            }

            if (score > 0) {
                score += entry.priority * 0.25;
                if (score > bestScore) {
                    bestScore = score;
                    bestEntry = entry;
                }
            }
        }

        if (bestEntry && bestScore >= 6) {
            return {
                text: bestEntry.text,
                whatsapp: Boolean(bestEntry.whatsapp),
                whatsappLabel: bestEntry.whatsappLabel || "Chat on WhatsApp",
                source: "knowledge-base"
            };
        }

        // Honest, helpful fallback without fabricating details
        return {
            text:
                "I want to give you accurate information without guessing! I can answer questions about Hafiz Abdullah Rabbani's introduction, Hifz-ul-Quran & education, skills, web development, AI & prompt engineering, e-commerce (Shopify, Amazon & eBay VA), digital marketing, graphic design/video editing, projects, and contact details.\n\n" +
                "For anything specific or personal assistance, please message Abdullah directly on WhatsApp (+92 370 5584743).",
            whatsapp: true,
            whatsappLabel: "Ask Abdullah on WhatsApp",
            source: "knowledge-base"
        };
    }

    // =====================================================================
    // DOM References
    // =====================================================================
    const elements = {
        fab: document.getElementById("chatbot-toggle"),
        badge: document.getElementById("chatbot-unread-badge"),
        win: document.getElementById("chatbot-window"),
        body: document.getElementById("chatbot-body"),
        messages: document.getElementById("chatbot-messages"),
        quickActions: document.getElementById("chatbot-quick-actions"),
        form: document.getElementById("chatbot-form"),
        input: document.getElementById("chatbot-input"),
        sendBtn: document.getElementById("chatbot-send"),
        errorBox: document.getElementById("chatbot-error"),
        charCount: document.getElementById("chatbot-char-count"),
        modeLabel: document.getElementById("chatbot-mode-label"),
        btnClear: document.getElementById("chatbot-clear"),
        btnMinimize: document.getElementById("chatbot-minimize"),
        btnMaximize: document.getElementById("chatbot-maximize"),
        btnClose: document.getElementById("chatbot-close")
    };

    if (!elements.fab || !elements.win || !elements.messages || !elements.form || !elements.input) {
        return;
    }

    // =====================================================================
    // State & Session Persistence
    // =====================================================================
    let messages = [];
    let isOpen = false;
    let isMinimized = false;
    let isMaximized = false;
    let isProcessing = false;
    let lastSendTime = 0;
    let sendTimestamps = [];
    let errorTimer = null;

    function formatTimestamp(isoOrDate) {
        const d = isoOrDate ? new Date(isoOrDate) : new Date();
        if (Number.isNaN(d.getTime())) return "";
        return d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
    }

    function saveHistory() {
        try {
            sessionStorage.setItem(CHATBOT_CONFIG.storageKey, JSON.stringify(messages.slice(-60)));
        } catch {
            // sessionStorage may be disabled in strict privacy modes
        }
    }

    function loadHistory() {
        try {
            const raw = sessionStorage.getItem(CHATBOT_CONFIG.storageKey);
            if (!raw) return [];
            const parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) return [];
            return parsed.filter(
                (m) => m && (m.role === "user" || m.role === "assistant") && typeof m.text === "string"
            );
        } catch {
            return [];
        }
    }

    function saveUiState() {
        try {
            sessionStorage.setItem(
                CHATBOT_CONFIG.stateKey,
                JSON.stringify({ isOpen, isMinimized, isMaximized, seenWelcome: messages.length > 0 })
            );
        } catch {
            // Ignore storage errors
        }
    }

    function loadUiState() {
        try {
            const raw = sessionStorage.getItem(CHATBOT_CONFIG.stateKey);
            return raw ? JSON.parse(raw) : null;
        } catch {
            return null;
        }
    }

    // =====================================================================
    // Safe DOM Message Rendering (Zero innerHTML injection)
    // =====================================================================
    function createMessageElement(msg) {
        const row = document.createElement("div");
        row.className = `chatbot-msg chatbot-msg-${msg.role === "user" ? "user" : "bot"}`;

        const bubble = document.createElement("div");
        bubble.className = "chatbot-bubble";

        const paragraphs = String(msg.text).split(/\n\n+/);
        paragraphs.forEach((para) => {
            const lines = para.split("\n");
            const isBulletBlock = lines.every((l) => /^[•\-*]\s+/.test(l.trim()));

            if (isBulletBlock) {
                const ul = document.createElement("ul");
                ul.className = "chatbot-bubble-list";
                lines.forEach((line) => {
                    const li = document.createElement("li");
                    li.textContent = line.trim().replace(/^[•\-*]\s+/, "");
                    ul.appendChild(li);
                });
                bubble.appendChild(ul);
            } else {
                const p = document.createElement("p");
                lines.forEach((line, idx) => {
                    if (idx > 0) p.appendChild(document.createElement("br"));
                    p.appendChild(document.createTextNode(line));
                });
                bubble.appendChild(p);
            }
        });

        if (msg.role === "assistant" && msg.whatsapp) {
            const waLink = document.createElement("a");
            waLink.className = "chatbot-inline-wa";
            waLink.href = buildWhatsAppUrl(msg.whatsappText);
            waLink.target = "_blank";
            waLink.rel = "noopener noreferrer";

            const icon = document.createElement("i");
            icon.className = "fab fa-whatsapp";
            icon.setAttribute("aria-hidden", "true");
            waLink.appendChild(icon);
            waLink.appendChild(
                document.createTextNode(" " + (msg.whatsappLabel || "Contact on WhatsApp"))
            );
            bubble.appendChild(waLink);
        }

        const meta = document.createElement("span");
        meta.className = "chatbot-timestamp";
        meta.textContent = formatTimestamp(msg.timestamp);

        row.appendChild(bubble);
        row.appendChild(meta);
        return row;
    }

    function scrollToBottom() {
        requestAnimationFrame(() => {
            elements.messages.scrollTop = elements.messages.scrollHeight;
        });
    }

    function renderAllMessages() {
        elements.messages.textContent = "";
        messages.forEach((msg) => {
            elements.messages.appendChild(createMessageElement(msg));
        });
        scrollToBottom();
    }

    function appendMessage(role, text, options = {}) {
        const msg = {
            role,
            text,
            timestamp: options.timestamp || new Date().toISOString(),
            whatsapp: Boolean(options.whatsapp),
            whatsappLabel: options.whatsappLabel || "",
            whatsappText: options.whatsappText || "",
            source: options.source || ""
        };
        messages.push(msg);
        saveHistory();
        elements.messages.appendChild(createMessageElement(msg));
        scrollToBottom();
        return msg;
    }

    function showTypingIndicator() {
        removeTypingIndicator();
        const typing = document.createElement("div");
        typing.className = "chatbot-msg chatbot-msg-bot chatbot-typing-row";
        typing.id = "chatbot-typing-indicator";
        typing.setAttribute("aria-label", "Assistant is typing");

        const bubble = document.createElement("div");
        bubble.className = "chatbot-bubble chatbot-typing-bubble";
        for (let i = 0; i < 3; i++) {
            const dot = document.createElement("span");
            dot.className = "chatbot-typing-dot";
            bubble.appendChild(dot);
        }
        typing.appendChild(bubble);
        elements.messages.appendChild(typing);
        scrollToBottom();
    }

    function removeTypingIndicator() {
        const existing = document.getElementById("chatbot-typing-indicator");
        if (existing) existing.remove();
    }

    function showError(message) {
        if (!elements.errorBox) return;
        elements.errorBox.textContent = message;
        elements.errorBox.hidden = false;
        clearTimeout(errorTimer);
        errorTimer = setTimeout(() => {
            elements.errorBox.hidden = true;
            elements.errorBox.textContent = "";
        }, 4500);
    }

    function clearError() {
        if (!elements.errorBox) return;
        clearTimeout(errorTimer);
        elements.errorBox.hidden = true;
        elements.errorBox.textContent = "";
    }

    function updateCharCounter() {
        if (!elements.charCount) return;
        const len = elements.input.value.length;
        elements.charCount.textContent = `${len}/${CHATBOT_CONFIG.maxMessageLength}`;
        elements.charCount.classList.toggle("warn", len >= CHATBOT_CONFIG.maxMessageLength - 60);
    }

    function autoResizeInput() {
        elements.input.style.height = "auto";
        elements.input.style.height = Math.min(elements.input.scrollHeight, 96) + "px";
    }

    function setBusy(busy) {
        isProcessing = busy;
        if (elements.sendBtn) {
            elements.sendBtn.disabled = busy;
        }
    }

    // =====================================================================
    // Window State Controls (Open, Minimize, Maximize, Close)
    // =====================================================================
    function syncUiClasses() {
        elements.win.classList.toggle("is-open", isOpen);
        elements.win.classList.toggle("is-minimized", isOpen && isMinimized);
        elements.win.classList.toggle("is-maximized", isOpen && !isMinimized && isMaximized);
        elements.win.setAttribute("aria-hidden", isOpen ? "false" : "true");
        elements.fab.setAttribute("aria-expanded", isOpen && !isMinimized ? "true" : "false");
        elements.fab.classList.toggle("is-active", isOpen);

        if (elements.btnMaximize) {
            const icon = elements.btnMaximize.querySelector("i");
            const maxActive = isOpen && !isMinimized && isMaximized;
            if (icon) {
                icon.className = maxActive ? "fas fa-compress" : "fas fa-expand";
            }
            elements.btnMaximize.setAttribute("aria-label", maxActive ? "Restore chat size" : "Maximize chat");
            elements.btnMaximize.setAttribute("title", maxActive ? "Restore size" : "Maximize");
        }

        if (elements.btnMinimize) {
            const icon = elements.btnMinimize.querySelector("i");
            const minActive = isOpen && isMinimized;
            if (icon) {
                icon.className = minActive ? "fas fa-chevron-up" : "fas fa-minus";
            }
            elements.btnMinimize.setAttribute("aria-label", minActive ? "Restore chat" : "Minimize chat");
            elements.btnMinimize.setAttribute("title", minActive ? "Restore" : "Minimize");
        }

        if (elements.badge && messages.length > 0) {
            elements.badge.hidden = true;
        }

        saveUiState();
    }

    function ensureWelcomeMessage() {
        if (messages.length === 0) {
            appendMessage("assistant", CHATBOT_CONFIG.welcomeMessage, {
                whatsapp: false,
                source: "welcome"
            });
        }
    }

    function openChat(focusInput = true) {
        isOpen = true;
        isMinimized = false;
        ensureWelcomeMessage();
        syncUiClasses();
        scrollToBottom();
        if (focusInput && window.innerWidth > 640) {
            setTimeout(() => elements.input.focus(), 160);
        }
    }

    function toggleMinimize() {
        if (!isOpen) {
            openChat();
            return;
        }
        isMinimized = !isMinimized;
        syncUiClasses();
        if (!isMinimized) {
            scrollToBottom();
        }
    }

    function toggleMaximize() {
        if (!isOpen) {
            openChat();
        }
        isMinimized = false;
        isMaximized = !isMaximized;
        syncUiClasses();
        scrollToBottom();
    }

    function closeChat() {
        isOpen = false;
        isMinimized = false;
        isMaximized = false;
        syncUiClasses();
        elements.fab.focus();
    }

    function resetConversation() {
        messages = [];
        try {
            sessionStorage.removeItem(CHATBOT_CONFIG.storageKey);
        } catch {
            // Ignore storage errors
        }
        elements.messages.textContent = "";
        clearError();
        ensureWelcomeMessage();
        syncUiClasses();
    }

    // =====================================================================
    // Input Validation & Anti-Spam Checks
    // =====================================================================
    function validateInput(rawText) {
        const cleaned = rawText.trim();
        if (!cleaned) {
            return { ok: false, error: "Please type a question first or pick a quick action below." };
        }
        if (cleaned.length > CHATBOT_CONFIG.maxMessageLength) {
            return {
                ok: false,
                error: `Please keep your message under ${CHATBOT_CONFIG.maxMessageLength} characters.`
            };
        }
        const now = Date.now();
        if (now - lastSendTime < CHATBOT_CONFIG.minSendIntervalMs) {
            return { ok: false, error: "Please wait a moment before sending another message." };
        }
        sendTimestamps = sendTimestamps.filter((ts) => now - ts < 60000);
        if (sendTimestamps.length >= CHATBOT_CONFIG.maxMessagesPerMinute) {
            return {
                ok: false,
                error: "Too many messages right now. Please pause briefly or chat on WhatsApp."
            };
        }
        const urlMatches = cleaned.match(/https?:\/\/|www\./gi);
        if (urlMatches && urlMatches.length > 3) {
            return { ok: false, error: "Please avoid pasting multiple links. Ask a short question instead." };
        }
        if (/(.)\1{14,}/.test(cleaned)) {
            return { ok: false, error: "Please enter a readable question." };
        }
        return { ok: true, value: cleaned };
    }

    // =====================================================================
    // Modular AI Backend API Client with Knowledge-Base Fallback
    // =====================================================================
    async function requestBackendAI(message) {
        if (!CHATBOT_CONFIG.apiEnabled || !CHATBOT_CONFIG.apiEndpoint) {
            return null;
        }
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), CHATBOT_CONFIG.requestTimeoutMs);

        try {
            const historyPayload = messages
                .slice(-6)
                .map((m) => ({ role: m.role, text: m.text.slice(0, 500) }));

            const response = await fetch(CHATBOT_CONFIG.apiEndpoint, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({ message, history: historyPayload }),
                signal: controller.signal
            });

            if (response.status === 429) {
                const errData = await response.json().catch(() => ({}));
                throw new Error(errData.error || "Rate limit reached. Please wait a moment.");
            }
            if (!response.ok) {
                return null; // Graceful fallback to local knowledge base
            }

            const data = await response.json();
            if (data && data.fallback === false && typeof data.reply === "string" && data.reply.trim()) {
                return {
                    text: data.reply.trim(),
                    whatsapp: /whatsapp|0370|5584743|contact|quote|price/i.test(data.reply),
                    whatsappLabel: "Contact on WhatsApp",
                    source: data.source || "ai-api"
                };
            }
            return null;
        } catch (err) {
            if (err && /rate limit/i.test(err.message)) {
                throw err;
            }
            // Network/offline/abort -> seamlessly fall back to local knowledge base
            return null;
        } finally {
            clearTimeout(timeoutId);
        }
    }

    function computeTypingDelay(replyText) {
        const scaled = CHATBOT_CONFIG.typingDelayMinMs + Math.min(replyText.length * 1.4, 380);
        return Math.min(scaled, CHATBOT_CONFIG.typingDelayMaxMs);
    }

    async function processUserMessage(rawText, directActionId = null) {
        if (isProcessing) return;
        clearError();

        const validation = validateInput(rawText);
        if (!validation.ok) {
            showError(validation.error);
            return;
        }

        const userText = validation.value;
        lastSendTime = Date.now();
        sendTimestamps.push(lastSendTime);

        appendMessage("user", userText);
        elements.input.value = "";
        updateCharCounter();
        autoResizeInput();

        setBusy(true);
        showTypingIndicator();

        try {
            let replyObj = null;

            // Quick actions return instant verified portfolio knowledge-base answers
            if (directActionId && KB_BY_ID[directActionId]) {
                const entry = KB_BY_ID[directActionId];
                replyObj = {
                    text: entry.text,
                    whatsapp: Boolean(entry.whatsapp),
                    whatsappLabel: entry.whatsappLabel || "Contact on WhatsApp",
                    source: "knowledge-base"
                };
            } else {
                replyObj = await requestBackendAI(userText);
                if (!replyObj) {
                    replyObj = matchKnowledgeBase(userText);
                }
            }

            const delay = computeTypingDelay(replyObj.text);
            await new Promise((resolve) => setTimeout(resolve, delay));

            removeTypingIndicator();
            appendMessage("assistant", replyObj.text, {
                whatsapp: replyObj.whatsapp,
                whatsappLabel: replyObj.whatsappLabel,
                source: replyObj.source
            });

            if (elements.modeLabel) {
                elements.modeLabel.textContent =
                    replyObj.source && replyObj.source !== "knowledge-base" && replyObj.source !== "welcome"
                        ? "Online • Live AI Connected"
                        : "Online • Portfolio AI";
            }
        } catch (err) {
            removeTypingIndicator();
            showError(err && err.message ? err.message : "Something went wrong. Please try again.");
            appendMessage(
                "assistant",
                "Sorry, I couldn't process that right now. You can try again in a moment or contact Hafiz Abdullah Rabbani directly on WhatsApp.",
                { whatsapp: true, whatsappLabel: "Chat on WhatsApp", source: "error" }
            );
        } finally {
            setBusy(false);
        }
    }

    // =====================================================================
    // Event Listeners
    // =====================================================================
    elements.fab.addEventListener("click", () => {
        if (!isOpen || isMinimized) {
            openChat();
        } else {
            closeChat();
        }
    });

    if (elements.btnMinimize) {
        elements.btnMinimize.addEventListener("click", toggleMinimize);
    }
    if (elements.btnMaximize) {
        elements.btnMaximize.addEventListener("click", toggleMaximize);
    }
    if (elements.btnClose) {
        elements.btnClose.addEventListener("click", closeChat);
    }
    if (elements.btnClear) {
        elements.btnClear.addEventListener("click", resetConversation);
    }

    elements.form.addEventListener("submit", (e) => {
        e.preventDefault();
        processUserMessage(elements.input.value);
    });

    elements.input.addEventListener("input", () => {
        updateCharCounter();
        autoResizeInput();
        if (elements.errorBox && !elements.errorBox.hidden && elements.input.value.trim()) {
            clearError();
        }
    });

    elements.input.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && !e.shiftKey) {
            e.preventDefault();
            processUserMessage(elements.input.value);
        }
    });

    if (elements.quickActions) {
        elements.quickActions.addEventListener("click", (e) => {
            const btn = e.target.closest(".chatbot-quick-btn");
            if (!btn) return;
            const action = btn.dataset.action;
            if (!action) return;

            if (action === "whatsapp") {
                // Open WhatsApp cleanly in a new tab AND record helpful chat message
                window.open(buildWhatsAppUrl(), "_blank", "noopener,noreferrer");
                if (!isProcessing) {
                    processUserMessage(QUICK_ACTION_PROMPTS.whatsapp, "whatsapp");
                }
                return;
            }

            const prompt = QUICK_ACTION_PROMPTS[action] || btn.textContent.trim();
            processUserMessage(prompt, action);
        });
    }

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && isOpen) {
            if (isMaximized) {
                isMaximized = false;
                syncUiClasses();
            } else {
                closeChat();
            }
        }
    });

    // =====================================================================
    // Hydrate Previous Session State
    // =====================================================================
    messages = loadHistory();
    if (messages.length > 0) {
        renderAllMessages();
    }
    const savedUi = loadUiState();
    if (savedUi && savedUi.seenWelcome && elements.badge) {
        elements.badge.hidden = true;
    }
    if (savedUi && savedUi.isOpen) {
        isOpen = true;
        isMinimized = Boolean(savedUi.isMinimized);
        isMaximized = Boolean(savedUi.isMaximized);
        ensureWelcomeMessage();
    }
    updateCharCounter();
    syncUiClasses();
})();
