/**
 * Hafiz Abdullah Rabbani — Portfolio Interactions & UI Logic
 */

const PORTFOLIO_WHATSAPP_NUMBER = "923705584743";
const PORTFOLIO_WHATSAPP_GREETING =
    "Assalam-o-Alaikum Abdullah! I visited your portfolio website and would like to discuss your services.";

function getWhatsAppUrl(customMessage) {
    const text = customMessage || PORTFOLIO_WHATSAPP_GREETING;
    return `https://wa.me/${PORTFOLIO_WHATSAPP_NUMBER}?text=${encodeURIComponent(text)}`;
}

// Detect Mobile / Touch Device
const isMobile = () => {
    return (
        /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) ||
        window.innerWidth <= 768 ||
        window.matchMedia("(pointer: coarse)").matches
    );
};

// Page Loader (with fallback timeout so it never hangs on slow/offline assets)
(function initLoader() {
    const loader = document.querySelector(".loader");
    if (!loader) return;
    let dismissed = false;
    const hideLoader = () => {
        if (dismissed) return;
        dismissed = true;
        loader.classList.add("fade-out");
        loader.setAttribute("aria-hidden", "true");
    };
    window.addEventListener("load", () => setTimeout(hideLoader, 1100));
    setTimeout(hideLoader, 3500);
})();

// Custom Cursor (Desktop non-touch only; restores native cursor inside chat/modals/inputs)
const cursor = document.querySelector(".cursor");
const follower = document.querySelector(".cursor-follower");

if (!isMobile() && cursor && follower) {
    document.body.classList.add("custom-cursor-active");

    document.addEventListener("mousemove", (e) => {
        const overNativeZone = Boolean(
            e.target &&
                e.target.closest &&
                e.target.closest(".chatbot-window, .project-modal-card, input, textarea, select")
        );

        if (overNativeZone) {
            cursor.style.opacity = "0";
            follower.style.opacity = "0";
            return;
        }

        cursor.style.opacity = "1";
        follower.style.opacity = "1";
        cursor.style.left = e.clientX + "px";
        cursor.style.top = e.clientY + "px";

        requestAnimationFrame(() => {
            follower.style.left = e.clientX + "px";
            follower.style.top = e.clientY + "px";
        });
    });

    document.addEventListener("mouseleave", () => {
        cursor.style.opacity = "0";
        follower.style.opacity = "0";
    });

    document.querySelectorAll("a, button, .glass-card, .btn").forEach((el) => {
        el.addEventListener("mouseenter", () => {
            cursor.classList.add("hover");
            follower.style.width = "48px";
            follower.style.height = "48px";
            follower.style.borderColor = "var(--accent-color)";
        });
        el.addEventListener("mouseleave", () => {
            cursor.classList.remove("hover");
            follower.style.width = "30px";
            follower.style.height = "30px";
            follower.style.borderColor = "rgba(0, 240, 255, 0.5)";
        });
    });
}

// Typing Animation
const typingTexts = [
    "Hafiz-ul-Quran",
    "Future Software Engineer",
    "AI Technology Learner",
    "Creative Web Developer",
    "Digital Entrepreneur",
    "Modern Tech Student"
];
const typingElement = document.querySelector(".typing-text");
if (typingElement) {
    let count = 0;
    let index = 0;
    function type() {
        const currentText = typingTexts[count % typingTexts.length];
        const letter = currentText.slice(0, ++index);
        typingElement.textContent = letter;

        if (letter.length === currentText.length) {
            setTimeout(() => {
                index = 0;
                count++;
                type();
            }, 1900);
        } else {
            setTimeout(type, 95);
        }
    }
    setTimeout(type, 1400);
}

// Scroll Progress, Active Nav Scroll-Spy & Back-to-Top
const scrollProgress = document.querySelector(".scroll-progress");
const backToTop = document.querySelector(".back-to-top");
const navBar = document.querySelector(".glass-nav");
const sections = document.querySelectorAll("section[id]");
const navAnchors = document.querySelectorAll(".nav-links a[href^='#']");

function updateScrollUi() {
    const scrollPx = window.scrollY || document.documentElement.scrollTop || 0;
    const maxScroll = Math.max(
        1,
        document.documentElement.scrollHeight - document.documentElement.clientHeight
    );
    const pct = Math.min(100, Math.max(0, (scrollPx / maxScroll) * 100));

    if (scrollProgress) {
        scrollProgress.style.width = `${pct}%`;
    }
    if (navBar) {
        navBar.classList.toggle("scrolled", scrollPx > 40);
    }
    if (backToTop) {
        backToTop.classList.toggle("show", scrollPx > 420);
    }

    // Active section highlight
    let currentSectionId = "home";
    sections.forEach((sec) => {
        const rect = sec.getBoundingClientRect();
        if (rect.top <= 160 && rect.bottom > 160) {
            currentSectionId = sec.id;
        }
    });
    navAnchors.forEach((anchor) => {
        const targetId = anchor.getAttribute("href").slice(1);
        anchor.classList.toggle("active", targetId === currentSectionId);
    });
}

window.addEventListener("scroll", updateScrollUi, { passive: true });
updateScrollUi();

if (backToTop) {
    backToTop.addEventListener("click", () => {
        window.scrollTo({ top: 0, behavior: "smooth" });
    });
}

// Mobile Navigation
const hamburger = document.querySelector(".hamburger");
const navLinks = document.querySelector(".nav-links");
const navLinksItems = document.querySelectorAll(".nav-links li a");

function setMobileMenuOpen(open) {
    if (!navLinks || !hamburger) return;
    navLinks.classList.toggle("active", open);
    hamburger.setAttribute("aria-expanded", open ? "true" : "false");
    const icon = hamburger.querySelector("i");
    if (icon) {
        icon.classList.toggle("fa-bars", !open);
        icon.classList.toggle("fa-times", open);
    }
    document.body.style.overflow = open ? "hidden" : "";
}

if (hamburger && navLinks) {
    hamburger.addEventListener("click", (e) => {
        e.stopPropagation();
        setMobileMenuOpen(!navLinks.classList.contains("active"));
    });

    navLinksItems.forEach((item) => {
        item.addEventListener("click", () => {
            setMobileMenuOpen(false);
        });
    });

    document.addEventListener("click", (e) => {
        if (
            navLinks.classList.contains("active") &&
            !navLinks.contains(e.target) &&
            !hamburger.contains(e.target)
        ) {
            setMobileMenuOpen(false);
        }
    });

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && navLinks.classList.contains("active")) {
            setMobileMenuOpen(false);
            hamburger.focus();
        }
    });
}

// Reveal Animation on Scroll
const reveals = document.querySelectorAll(".reveal");
function reveal() {
    const windowHeight = window.innerHeight;
    const elementVisible = 100;

    reveals.forEach((revealEl) => {
        const elementTop = revealEl.getBoundingClientRect().top;
        if (elementTop < windowHeight - elementVisible) {
            revealEl.classList.add("active");
        }
    });
}
window.addEventListener("scroll", reveal, { passive: true });
reveal();

// Progress bar animation via IntersectionObserver + safe fallback
const progressBars = document.querySelectorAll(".progress");
if (progressBars.length) {
    const fillBar = (bar) => {
        if (bar.classList.contains("animated")) return;
        const width = bar.getAttribute("data-width") || bar.dataset.width || "0%";
        requestAnimationFrame(() => {
            bar.style.width = width;
        });
        bar.classList.add("animated");
    };

    if ("IntersectionObserver" in window) {
        const progressObserver = new IntersectionObserver(
            (entries, observer) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        fillBar(entry.target);
                        observer.unobserve(entry.target);
                    }
                });
            },
            { threshold: 0.15 }
        );
        progressBars.forEach((bar) => progressObserver.observe(bar));
    } else {
        progressBars.forEach(fillBar);
    }
}

// Project Details Modal
const PROJECT_DETAILS = {
    "ai-media": {
        category: "AI Video Editing & Creative Tech",
        title: "AI Website Concepts",
        description:
            "Futuristic video editing concepts and cinematic visuals crafted with Glassmorphism aesthetics, inspired by luxury creative studios and modern digital production brands.",
        tags: ["AI Tools", "Future UI", "Video Editing", "Motion Graphics"],
        highlights: [
            "Cinematic visual storytelling and smooth transitions",
            "Glassmorphism-inspired futuristic visual direction",
            "Motion graphics, visual effects, and creative content workflows",
            "AI-assisted editing and modern creative presentation"
        ],
        waMessage:
            "Assalam-o-Alaikum Abdullah! I viewed your AI Website Concepts project and would like to discuss AI media or video editing services."
    },
    "portfolio-web": {
        category: "Web Development",
        title: "Premium Portfolio Website",
        description:
            "A modern developer portfolio featuring a centered circular profile avatar, glassmorphic responsive cards, dynamic typing effects, permanent WhatsApp integration, and an interactive AI assistant.",
        tags: ["HTML5 & CSS3", "JavaScript", "Responsive UI", "AI Chatbot"],
        highlights: [
            "Mobile-first responsive layout across phone, tablet, and desktop",
            "Scroll reveal animations, skill progress bars, and dynamic typing text",
            "Floating AI knowledge-base chatbot with modular backend API support",
            "Permanent bottom-right WhatsApp button with prefilled greeting"
        ],
        waMessage:
            "Assalam-o-Alaikum Abdullah! I viewed your Premium Portfolio Website project and would like to discuss building a website."
    },
    "ecommerce-store": {
        category: "E-Commerce & Store Management",
        title: "E-Commerce & Store Management",
        description:
            "Custom high-performance Shopify storefronts and Virtual Assistant support focused on clean product presentation, dropshipping readiness, and customer-first operations.",
        tags: ["Shopify", "Digital Marketing", "Amazon VA", "eBay VA"],
        highlights: [
            "Shopify dropshipping storefront setup and responsive product pages",
            "Product description optimization and listing management",
            "Amazon and eBay Virtual Assistant order tracking and buyer support",
            "Conversion-minded layout and strategic digital marketing support"
        ],
        waMessage:
            "Assalam-o-Alaikum Abdullah! I viewed your E-Commerce & Store Management project and would like to discuss Shopify, Amazon, or eBay services."
    }
};

const projectModal = document.getElementById("project-modal");
if (projectModal) {
    const modalCategory = document.getElementById("project-modal-category");
    const modalTitle = document.getElementById("project-modal-title");
    const modalDesc = document.getElementById("project-modal-desc");
    const modalTags = document.getElementById("project-modal-tags");
    const modalHighlights = document.getElementById("project-modal-highlights");
    const modalWa = document.getElementById("project-modal-wa");
    const modalClose = document.getElementById("project-modal-close");
    let lastFocusedTrigger = null;

    const closeModal = () => {
        projectModal.hidden = true;
        document.body.style.overflow = "";
        if (lastFocusedTrigger) {
            lastFocusedTrigger.focus();
            lastFocusedTrigger = null;
        }
    };

    const openModal = (projectKey, triggerEl) => {
        const info = PROJECT_DETAILS[projectKey];
        if (!info) return;
        lastFocusedTrigger = triggerEl || null;

        modalCategory.textContent = info.category;
        modalTitle.textContent = info.title;
        modalDesc.textContent = info.description;

        modalTags.textContent = "";
        info.tags.forEach((tag) => {
            const span = document.createElement("span");
            span.className = "tag-pill blue-pill";
            span.textContent = tag;
            modalTags.appendChild(span);
        });

        modalHighlights.textContent = "";
        info.highlights.forEach((item) => {
            const li = document.createElement("li");
            const icon = document.createElement("i");
            icon.className = "fas fa-check-circle";
            icon.setAttribute("aria-hidden", "true");
            li.appendChild(icon);
            li.appendChild(document.createTextNode(" " + item));
            modalHighlights.appendChild(li);
        });

        if (modalWa) {
            modalWa.href = getWhatsAppUrl(info.waMessage);
        }

        projectModal.hidden = false;
        document.body.style.overflow = "hidden";
        if (modalClose) modalClose.focus();
    };

    document.querySelectorAll(".project-btn[data-project]").forEach((btn) => {
        btn.addEventListener("click", () => {
            openModal(btn.dataset.project, btn);
        });
    });

    projectModal.querySelectorAll("[data-close-modal='true']").forEach((el) => {
        el.addEventListener("click", closeModal);
    });
    if (modalClose) {
        modalClose.addEventListener("click", closeModal);
    }

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && !projectModal.hidden) {
            closeModal();
        }
    });
}

// Contact Form Validation & WhatsApp Handoff
const contactForm = document.getElementById("contact-form");
const contactStatus = document.getElementById("contact-form-status");
if (contactForm && contactStatus) {
    contactForm.addEventListener("submit", (e) => {
        e.preventDefault();

        const nameInput = document.getElementById("contact-name");
        const emailInput = document.getElementById("contact-email");
        const msgInput = document.getElementById("contact-message");

        const name = nameInput ? nameInput.value.trim() : "";
        const email = emailInput ? emailInput.value.trim() : "";
        const message = msgInput ? msgInput.value.trim() : "";

        contactStatus.textContent = "";
        contactStatus.className = "form-status";

        if (name.length < 2) {
            contactStatus.classList.add("error");
            contactStatus.textContent = "Please enter your full name (at least 2 characters).";
            if (nameInput) nameInput.focus();
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            contactStatus.classList.add("error");
            contactStatus.textContent = "Please enter a valid email address.";
            if (emailInput) emailInput.focus();
            return;
        }
        if (message.length < 8) {
            contactStatus.classList.add("error");
            contactStatus.textContent = "Please write a brief message (at least 8 characters).";
            if (msgInput) msgInput.focus();
            return;
        }

        const waMessage = `Assalam-o-Alaikum Abdullah! My name is ${name} (${email}). ${message}`;

        contactStatus.classList.add("success");
        const note = document.createElement("p");
        note.textContent =
            "Thank you! Your message has been validated. Since this static portfolio has no mail server connected yet, tap below to send it directly to Abdullah on WhatsApp or email.";
        contactStatus.appendChild(note);

        const actionRow = document.createElement("div");
        actionRow.className = "form-status-actions";

        const waBtn = document.createElement("a");
        waBtn.className = "btn whatsapp-btn form-wa-link";
        waBtn.href = getWhatsAppUrl(waMessage);
        waBtn.target = "_blank";
        waBtn.rel = "noopener noreferrer";
        const waIcon = document.createElement("i");
        waIcon.className = "fab fa-whatsapp";
        waIcon.setAttribute("aria-hidden", "true");
        waBtn.appendChild(waIcon);
        waBtn.appendChild(document.createTextNode(" Send via WhatsApp"));
        actionRow.appendChild(waBtn);

        const mailBtn = document.createElement("a");
        mailBtn.className = "btn secondary-btn form-wa-link";
        mailBtn.href = `mailto:rabbaniabdullah333@gmail.com?subject=${encodeURIComponent(
            "Portfolio Inquiry from " + name
        )}&body=${encodeURIComponent(message + "\n\nFrom: " + name + " <" + email + ">")}`;
        const mailIcon = document.createElement("i");
        mailIcon.className = "fas fa-envelope";
        mailIcon.setAttribute("aria-hidden", "true");
        mailBtn.appendChild(mailIcon);
        mailBtn.appendChild(document.createTextNode(" Open Email App"));
        actionRow.appendChild(mailBtn);

        contactStatus.appendChild(actionRow);
        contactForm.reset();
    });
}

// Handle window resize cleanly
let resizeTimer;
window.addEventListener("resize", () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
        if (window.innerWidth > 768 && navLinks && navLinks.classList.contains("active")) {
            setMobileMenuOpen(false);
        }
        updateScrollUi();
    }, 200);
});

// Safe Particles.js Initialization (never throws if CDN is blocked/offline)
if (typeof window.particlesJS === "function" && document.getElementById("particles-js")) {
    const particleCount = isMobile() ? 35 : 70;
    window.particlesJS("particles-js", {
        particles: {
            number: {
                value: particleCount,
                density: { enable: true, value_area: 800 }
            },
            color: { value: ["#00f0ff", "#7000ff", "#d4af37", "#ffffff"] },
            shape: {
                type: "circle",
                stroke: { width: 0, color: "#000000" }
            },
            opacity: {
                value: 0.45,
                random: true,
                anim: { enable: true, speed: 1, opacity_min: 0.1, sync: false }
            },
            size: {
                value: 3,
                random: true,
                anim: { enable: true, speed: 2, size_min: 0.1, sync: false }
            },
            line_linked: {
                enable: true,
                distance: 150,
                color: "#00f0ff",
                opacity: 0.18,
                width: 1
            },
            move: {
                enable: true,
                speed: 1.8,
                direction: "none",
                random: true,
                straight: false,
                out_mode: "out",
                bounce: false
            }
        },
        interactivity: {
            detect_on: "canvas",
            events: {
                onhover: { enable: !isMobile(), mode: "grab" },
                onclick: { enable: false, mode: "push" },
                resize: true
            },
            modes: {
                grab: { distance: 140, line_linked: { opacity: 0.45 } }
            }
        },
        retina_detect: true
    });
}
