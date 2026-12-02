(function (Drupal, once) {
    "use strict";

    const STORAGE_KEY = "membership_dashboard_nav_collapsed";

    /**
     * Measures the bottom edge of any fixed/sticky site header and Drupal toolbar
     * so the sticky sidebar and anchor scroll-margin always clear them.
     */
    function computeStickyOffset(dashboardElement) {
        let maxBottom = 0;
        const candidates = document.querySelectorAll(
            "header, nav, #header, .site-header, .navbar, #navbar, #toolbar-bar, .toolbar-tray.is-active, .admin-toolbar"
        );

        candidates.forEach((el) => {
            if (dashboardElement.contains(el)) {
                return;
            }
            const style = window.getComputedStyle(el);
            if (style.display === "none" || style.visibility === "hidden") {
                return;
            }
            if (style.position !== "fixed" && style.position !== "sticky") {
                return;
            }
            const rect = el.getBoundingClientRect();
            if (rect.height <= 0 || rect.height > 260) {
                return;
            }
            if (rect.top <= 120 && rect.bottom > maxBottom) {
                maxBottom = rect.bottom;
            }
        });

        const displaceTop = parseFloat(
            window.getComputedStyle(document.documentElement).getPropertyValue("--drupal-displace-offset-top")
        );
        if (!Number.isNaN(displaceTop) && displaceTop > maxBottom) {
            maxBottom = displaceTop;
        }

        return Math.ceil(maxBottom) + 20;
    }

    Drupal.behaviors.dashboardNav = {
        attach: function (context) {
            const sidebars = once("dashboard-nav", ".dashboard-sidebar", context);

            sidebars.forEach((sidebar) => {
                const dashboardEl = sidebar.closest(".esn-membership-manager-dashboard") || document.documentElement;
                const toggleButton = sidebar.querySelector(".dashboard-sidebar-toggle");
                const toggleIcon = toggleButton?.querySelector(".material-symbols-outlined");
                const navLinks = Array.from(sidebar.querySelectorAll(".dashboard-nav-link"));

                const isMobile = () => window.innerWidth <= 768;

                const updateStickyOffset = () => {
                    const offset = computeStickyOffset(dashboardEl);
                    dashboardEl.style.setProperty("--dashboard-sticky-offset", offset + "px");
                };

                const syncToggleState = () => {
                    if (!toggleButton || !toggleIcon) {
                        return;
                    }
                    if (isMobile()) {
                        const open = sidebar.classList.contains("is-open");
                        toggleButton.setAttribute("aria-expanded", open ? "true" : "false");
                        toggleIcon.textContent = open ? "close" : "menu";
                    } else {
                        const collapsed = sidebar.classList.contains("is-collapsed");
                        toggleButton.setAttribute("aria-expanded", collapsed ? "false" : "true");
                        toggleIcon.textContent = collapsed ? "menu" : "menu_open";
                    }
                };

                // Restore persisted desktop collapse state.
                try {
                    if (!isMobile() && window.localStorage.getItem(STORAGE_KEY) === "true") {
                        sidebar.classList.add("is-collapsed");
                    }
                } catch {
                    // Ignore storage restrictions.
                }
                syncToggleState();
                updateStickyOffset();

                if (toggleButton) {
                    toggleButton.addEventListener("click", () => {
                        if (isMobile()) {
                            sidebar.classList.toggle("is-open");
                        } else {
                            sidebar.classList.toggle("is-collapsed");
                            try {
                                window.localStorage.setItem(
                                    STORAGE_KEY,
                                    sidebar.classList.contains("is-collapsed") ? "true" : "false"
                                );
                            } catch {
                                // Ignore storage restrictions.
                            }
                        }
                        syncToggleState();
                    });
                }

                let rafPending = false;
                const scheduleOffsetUpdate = () => {
                    if (rafPending) {
                        return;
                    }
                    rafPending = true;
                    window.requestAnimationFrame(() => {
                        rafPending = false;
                        updateStickyOffset();
                    });
                };

                window.addEventListener("resize", () => {
                    syncToggleState();
                    scheduleOffsetUpdate();
                });
                window.addEventListener("scroll", scheduleOffsetUpdate, {passive: true});

                const setActiveLink = (sectionID) => {
                    navLinks.forEach((link) => {
                        const isMatch = link.getAttribute("data-section-target") === sectionID;
                        link.classList.toggle("is-active", isMatch);
                        if (isMatch) {
                            link.setAttribute("aria-current", "location");
                        } else {
                            link.removeAttribute("aria-current");
                        }
                    });
                };

                navLinks.forEach((link) => {
                    link.addEventListener("click", (event) => {
                        const targetID = link.getAttribute("data-section-target");
                        const targetEl = targetID ? document.getElementById(targetID) : null;
                        if (targetEl) {
                            event.preventDefault();
                            updateStickyOffset();
                            targetEl.scrollIntoView({behavior: "smooth", block: "start"});
                            setActiveLink(targetID);
                            if (window.history && window.history.replaceState) {
                                window.history.replaceState(null, "", "#" + targetID);
                            }
                        }
                        if (isMobile()) {
                            sidebar.classList.remove("is-open");
                            syncToggleState();
                        }
                    });
                });

                // Highlight active section on scroll.
                if ("IntersectionObserver" in window && navLinks.length > 0) {
                    const targets = navLinks
                        .map((link) => document.getElementById(link.getAttribute("data-section-target") || ""))
                        .filter(Boolean);

                    if (targets.length > 0) {
                        const observer = new IntersectionObserver(
                            (entries) => {
                                const visible = entries
                                    .filter((entry) => entry.isIntersecting)
                                    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);

                                if (visible.length > 0 && visible[0].target.id) {
                                    setActiveLink(visible[0].target.id);
                                }
                            },
                            {
                                rootMargin: "-15% 0px -65% 0px",
                                threshold: 0,
                            }
                        );

                        targets.forEach((target) => observer.observe(target));
                    }
                }
            });
        },
    };
})(Drupal, once);
