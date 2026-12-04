/**
 * UniSwap - Core Frontend JavaScript Utility
 * CSRF injection, Toast notifications, AJAX helpers, Wishlist toggling, and Confirm modals
 */

(function (window, document) {
    'use strict';

    const UniSwap = {
        csrfToken: '',

        init() {
            // Retrieve CSRF token from meta tag
            const metaTag = document.querySelector('meta[name="csrf-token"]');
            if (metaTag) {
                this.csrfToken = metaTag.getAttribute('content');
            }

            // Bind global wishlist click handlers
            document.addEventListener('click', (e) => {
                const btn = e.target.closest('.wishlist-toggle-btn');
                if (btn) {
                    e.preventDefault();
                    const productId = btn.dataset.productId;
                    if (productId) {
                        this.toggleWishlist(productId, btn);
                    }
                }
            });

            // Initialize all Bootstrap tooltips if available
            if (window.bootstrap && bootstrap.Tooltip) {
                const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                tooltipTriggerList.map(el => new bootstrap.Tooltip(el));
            }

            // Initialize Notification Bell polling & dropdown if logged in
            if (document.getElementById('notifDropdown')) {
                this.initNotifications();
            }

            // Intercept destructive forms with [data-confirm] via Bootstrap confirmation modal
            document.addEventListener('submit', (e) => {
                if (e.defaultPrevented) return;
                const form = e.target;
                if (!form || form.tagName !== 'FORM') return;

                if (form.dataset.confirm && !form.dataset.confirmed) {
                    e.preventDefault();
                    const msg = form.dataset.confirm;
                    const title = form.dataset.confirmTitle || 'Confirm Action';
                    this.confirm(title, msg, () => {
                        form.dataset.confirmed = '1';
                        this.applySubmitLoading(form);
                        form.submit();
                    });
                    return;
                }

                // Loading state on standard POST forms (skip GET search/filter/CSV exports)
                if ((form.method || '').toUpperCase() === 'POST' && !form.hasAttribute('data-no-loading')) {
                    this.applySubmitLoading(form);
                }
            });
        },

        applySubmitLoading(form) {
            const btn = form.querySelector('button[type="submit"]:not([disabled])');
            if (!btn || btn.dataset.loadingApplied) return;
            btn.dataset.loadingApplied = '1';
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> ${btn.textContent.trim()}`;
        },

        initNotifications() {
            const notifListEl = document.getElementById('navNotifList');
            const notifBadge  = document.getElementById('nav-notif-badge');
            const chatBadge   = document.getElementById('nav-chat-badge');
            const markAllBtn  = document.getElementById('markAllNotifsBtn');
            const baseUrl     = window.UNISWAP_BASE_URL || '';

            const updateBadge = (el, count) => {
                if (!el) return;
                const n = Number(count || 0);
                if (n > 0) {
                    el.textContent = n > 9 ? '9+' : String(n);
                    el.classList.remove('d-none');
                } else {
                    el.textContent = '0';
                    el.classList.add('d-none');
                }
            };

            const iconForType = (type) => {
                switch (type) {
                    case 'chat':       return 'bi-chat-dots-fill text-primary';
                    case 'order':      return 'bi-box2-fill text-success';
                    case 'review':     return 'bi-star-fill text-warning';
                    case 'price_drop': return 'bi-arrow-down-circle-fill text-danger';
                    default:           return 'bi-bell-fill text-info';
                }
            };

            const renderNotifications = (items) => {
                if (!notifListEl) return;
                if (!items || items.length === 0) {
                    notifListEl.innerHTML = '<div class="p-3 text-center text-muted small">No notifications yet.</div>';
                    return;
                }
                notifListEl.innerHTML = items.map(n => {
                    const targetHref = this.safeUrl(n.href, `${baseUrl}/student/notifications.php`);
                    const safeHref = this.escapeHtml(targetHref);
                    const safeTime = this.escapeHtml(n.time_ago);
                    // n.message is already escaped server-side by api/notifications.php via e()
                    return `
                        <a href="${safeHref}" data-notif-id="${Number(n.id)}" class="dropdown-item px-3 py-2 border-bottom text-wrap nav-notif-item ${!n.is_read ? 'bg-light fw-semibold' : ''}">
                            <div class="d-flex align-items-start gap-2">
                                <i class="bi ${iconForType(n.type)} mt-1"></i>
                                <div class="flex-grow-1 small">
                                    <div class="text-dark" style="line-height:1.35;">${n.message}</div>
                                    <div class="text-muted mt-1" style="font-size:0.7rem;">${safeTime}</div>
                                </div>
                                ${!n.is_read ? '<span class="p-1 bg-primary rounded-circle mt-2 flex-shrink-0"></span>' : ''}
                            </div>
                        </a>
                    `;
                }).join('');
            };

            const fetchNotifications = async () => {
                if (document.hidden) return;
                const res = await this.fetch(`${baseUrl}/api/notifications.php?action=list`);
                if (res && res.success) {
                    updateBadge(notifBadge, res.unread_count);
                    updateBadge(chatBadge, res.unread_messages_count);
                    renderNotifications(res.data || []);
                }
            };

            if (markAllBtn) {
                markAllBtn.addEventListener('click', async (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    const res = await this.fetch(`${baseUrl}/api/notifications.php?action=mark_all_read`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({ action: 'mark_all_read', csrf_token: this.csrfToken })
                    });
                    if (res && res.success) {
                        updateBadge(notifBadge, 0);
                        fetchNotifications();
                    }
                });
            }

            if (notifListEl) {
                notifListEl.addEventListener('click', (e) => {
                    const item = e.target.closest('.nav-notif-item');
                    if (item && item.dataset.notifId) {
                        const fd = new URLSearchParams({ action: 'mark_read', id: item.dataset.notifId, csrf_token: this.csrfToken });
                        if (navigator.sendBeacon) {
                            navigator.sendBeacon(`${baseUrl}/api/notifications.php`, fd);
                        } else {
                            this.fetch(`${baseUrl}/api/notifications.php`, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                body: fd
                            });
                        }
                    }
                });
            }

            fetchNotifications();
            let notifTimer = setInterval(fetchNotifications, 5000);
            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    clearInterval(notifTimer);
                    notifTimer = null;
                } else {
                    fetchNotifications();
                    if (!notifTimer) notifTimer = setInterval(fetchNotifications, 5000);
                }
            });
        },

        /**
         * Fetch wrapper that automatically appends CSRF token and processes JSON responses
         */
        async fetch(url, options = {}) {
            const defaults = {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            };

            if (this.csrfToken) {
                defaults.headers['X-CSRF-Token'] = this.csrfToken;
            }

            // Merge headers
            options.headers = Object.assign({}, defaults.headers, options.headers || {});

            try {
                const response = await window.fetch(url, options);
                const contentType = response.headers.get('content-type') || '';

                if (contentType.includes('application/json')) {
                    const data = await response.json();
                    if (!response.ok && !data.message) {
                        data.message = `Request failed with status ${response.status}`;
                    }
                    return data;
                } else {
                    const text = await response.text();
                    return {
                        success: response.ok,
                        data: text,
                        message: response.ok ? '' : `HTTP ${response.status}`
                    };
                }
            } catch (err) {
                console.error('[UniSwap fetch error]', err);
                return {
                    success: false,
                    message: 'Network error. Please check your connection.'
                };
            }
        },

        /**
         * Dynamic Toast Notification Manager
         */
        toast(message, type = 'success', title = '') {
            let container = document.getElementById('uniswap-toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'uniswap-toast-container';
                container.className = 'toast-container-custom';
                document.body.appendChild(container);
            }

            const id = 'toast-' + Math.random().toString(36).substring(2, 9);
            const iconMap = {
                success: 'bi-check-circle-fill text-success',
                danger: 'bi-exclamation-octagon-fill text-danger',
                warning: 'bi-exclamation-triangle-fill text-warning',
                info: 'bi-info-circle-fill text-primary'
            };

            const iconClass = iconMap[type] || iconMap.info;
            const headerTitle = this.escapeHtml(title || (type.charAt(0).toUpperCase() + type.slice(1)));
            const safeMsg = this.escapeHtml(message);

            const toastHtml = `
                <div id="${id}" class="toast align-items-center bg-white shadow-lg border-0 mb-3" role="alert" aria-live="assertive" aria-atomic="true" style="border-radius:12px; min-width:300px; max-width:92vw;">
                    <div class="toast-header border-bottom-0 pb-1 pt-3 px-3">
                        <i class="bi ${iconClass} me-2 fs-5"></i>
                        <strong class="me-auto text-dark">${headerTitle}</strong>
                        <small class="text-muted">just now</small>
                        <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                    <div class="toast-body text-secondary px-3 pb-3 pt-1">
                        ${safeMsg}
                    </div>
                </div>
            `;

            container.insertAdjacentHTML('beforeend', toastHtml);
            const toastEl = document.getElementById(id);
            if (window.bootstrap && bootstrap.Toast) {
                const toastInstance = new bootstrap.Toast(toastEl, { delay: 4500 });
                toastInstance.show();
                toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
            } else {
                setTimeout(() => toastEl.remove(), 4500);
            }
        },

        /**
         * Global Wishlist Toggle Action
         */
        async toggleWishlist(productId, btnElement) {
            const res = await this.fetch(`${window.UNISWAP_BASE_URL || ''}/api/wishlist_toggle.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ product_id: productId })
            });

            if (res.success) {
                const isSaved = res.data && res.data.is_saved;
                btnElement.classList.toggle('active', isSaved);
                const icon = btnElement.querySelector('i');
                if (icon) {
                    if (isSaved) {
                        icon.className = 'bi bi-heart-fill text-danger';
                    } else {
                        icon.className = 'bi bi-heart';
                    }
                }

                // Update navbar wishlist count badge if present
                const badge = document.getElementById('nav-wishlist-count');
                if (badge && res.data.total_wishlist !== undefined) {
                    badge.textContent = res.data.total_wishlist;
                    badge.style.display = res.data.total_wishlist > 0 ? 'inline-block' : 'none';
                }

                this.toast(res.message, isSaved ? 'success' : 'info', 'Wishlist');
            } else {
                if (res.message && res.message.includes('login')) {
                    this.toast('Please log in to save items to your wishlist.', 'warning', 'Login Required');
                    setTimeout(() => {
                        window.location.href = `${window.UNISWAP_BASE_URL || ''}/auth/login.php?redirect=` + encodeURIComponent(window.location.pathname);
                    }, 1200);
                } else {
                    this.toast(res.message || 'Could not update wishlist.', 'danger');
                }
            }
        },

        /**
         * Dynamic Confirmation Modal
         */
        confirm(title, message, onConfirmCallback) {
            let modalEl = document.getElementById('uniswap-confirm-modal');
            if (!modalEl) {
                const modalHtml = `
                    <div class="modal fade" id="uniswap-confirm-modal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
                                <div class="modal-header border-bottom-0 pt-4 px-4">
                                    <h5 class="modal-title fw-bold" id="confirm-modal-title">Confirm Action</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body text-secondary px-4 py-2" id="confirm-modal-body">
                                    Are you sure you want to proceed?
                                </div>
                                <div class="modal-footer border-top-0 pb-4 px-4">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius:8px;">Cancel</button>
                                    <button type="button" class="btn btn-danger" id="confirm-modal-btn" style="border-radius:8px;">Confirm</button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                document.body.insertAdjacentHTML('beforeend', modalHtml);
                modalEl = document.getElementById('uniswap-confirm-modal');
            }

            document.getElementById('confirm-modal-title').textContent = title;
            document.getElementById('confirm-modal-body').textContent = message;

            const confirmBtn = document.getElementById('confirm-modal-btn');
            const newConfirmBtn = confirmBtn.cloneNode(true);
            confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);

            const modalInstance = new bootstrap.Modal(modalEl);

            newConfirmBtn.addEventListener('click', () => {
                modalInstance.hide();
                if (typeof onConfirmCallback === 'function') {
                    onConfirmCallback();
                }
            });

            modalInstance.show();
        },

        formatPrice(amount) {
            return '₹' + Number(amount || 0).toLocaleString('en-IN');
        },

        escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        },

        safeUrl(rawUrl, fallback = '#') {
            const val = String(rawUrl ?? '').trim();
            if (!val) return fallback;
            if (/^https?:\/\//i.test(val) || (val.startsWith('/') && !/^\/[\\/]/.test(val))) {
                return val;
            }
            return fallback;
        }
    };

    window.UniSwap = UniSwap;
    document.addEventListener('DOMContentLoaded', () => UniSwap.init());

})(window, document);
