/**
 * Pankh LMS — Lightweight Client Helpers
 *
 * Uses Alpine.js only where lightweight UI interactivity is needed
 * (e.g., responsive sidebar drawer state).
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('pankhShell', () => ({
        sidebarOpen: false,
        toggleSidebar() {
            this.sidebarOpen = !this.sidebarOpen;
        },
        closeSidebar() {
            this.sidebarOpen = false;
        },
    }));

    /**
     * Razorpay Standard Checkout. Options (public key ID + gateway order ID)
     * come from the server as JSON. A successful payment is only handed to
     * the server for verification; this component never declares success.
     */
    Alpine.data('pankhCheckout', (config) => ({
        state: 'idle', // idle | opening | processing | checking | cancelled | unavailable
        hadFailure: false,
        options: {},

        init() {
            const source = document.getElementById(config.optionsId);
            this.options = source ? JSON.parse(source.textContent) : {};

            if (config.autoOpen) {
                this.open();
            }
        },

        open() {
            if (this.state === 'processing' || this.state === 'checking' || this.state === 'opening') {
                return;
            }

            if (typeof window.Razorpay !== 'function' || !this.options.order_id) {
                this.state = 'unavailable';
                return;
            }

            this.state = 'opening';
            this.hadFailure = false;

            const checkout = new window.Razorpay(Object.assign({}, this.options, {
                handler: (response) => this.verify(response),
                modal: Object.assign({}, this.options.modal || {}, {
                    ondismiss: () => this.dismissed(),
                }),
            }));

            // Checkout lets the customer retry inside the window; remember the
            // failure so the server can record it from the gateway API on close.
            checkout.on('payment.failed', () => {
                this.hadFailure = true;
            });

            checkout.open();
            this.state = 'idle';
        },

        verify(response) {
            this.state = 'processing';

            const form = this.$refs.verifyForm;
            form.elements.gateway_payment_id.value = response.razorpay_payment_id || '';
            form.elements.gateway_order_id.value = response.razorpay_order_id || '';
            form.elements.signature.value = response.razorpay_signature || '';
            form.submit();
        },

        dismissed() {
            if (this.state === 'processing') {
                return;
            }

            if (this.hadFailure) {
                this.state = 'checking';
                this.$refs.failedForm.submit();
                return;
            }

            this.state = 'cancelled';
        },
    }));
});

document.addEventListener('DOMContentLoaded', () => {
    const header = document.querySelector('.pankh-site-header--fixed');
    const spacer = document.querySelector('.pankh-site-header-spacer');

    if (header && spacer) {
        const syncHeaderOffset = () => {
            const height = header.offsetHeight + 'px';
            spacer.style.height = height;
            document.documentElement.style.setProperty('--pankh-header-offset', height);
        };

        syncHeaderOffset();

        if ('ResizeObserver' in window) {
            new ResizeObserver(syncHeaderOffset).observe(header);
        } else {
            window.addEventListener('resize', syncHeaderOffset);
        }
    }

    const counters = document.querySelectorAll('[data-count]');

    if (counters.length === 0) {
        return;
    }

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const animate = (el) => {
        const target = Number.parseInt(el.getAttribute('data-count') || '0', 10);
        const suffix = el.getAttribute('data-suffix') || '';

        if (reduceMotion || !Number.isFinite(target)) {
            el.textContent = `${target}${suffix}`;
            return;
        }

        const duration = 900;
        const start = performance.now();

        const step = (now) => {
            const progress = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = `${Math.round(target * eased)}${suffix}`;

            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };

        requestAnimationFrame(step);
    };

    if (!('IntersectionObserver' in window)) {
        counters.forEach(animate);
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) {
                return;
            }

            animate(entry.target);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.4 });

    counters.forEach((el) => observer.observe(el));
});
