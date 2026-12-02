(function (Drupal, once) {
    "use strict";

    Drupal.behaviors.dashboardInlineEdit = {
        attach: function (context) {
            const editButtons = once(
                "dashboard-inline-edit",
                ".panel-button-text[data-submit-id]",
                context
            );
            editButtons.forEach((button) => {
                button.addEventListener("click", (event) => {
                    event.preventDefault();

                    const panel = button.closest(".panel");
                    const targetGrid = panel ? panel.querySelector(".info-grid") : null;
                    if (!targetGrid) {
                        return;
                    }

                    const inputs = targetGrid.querySelectorAll(".info-value");
                    const state = button.textContent.trim().toLowerCase();

                    if (state === "edit") {
                        inputs.forEach((input) => {
                            input.removeAttribute("readonly");
                            input.removeAttribute("tabindex");
                            input.dataset.originalValue = input.value;
                        });

                        if (inputs.length > 0) {
                            inputs[0].focus();
                        }

                        button.textContent = "Save";
                    } else if (state === "save") {
                        let hasChanges = false;
                        inputs.forEach((input) => {
                            if (input.value !== input.dataset.originalValue) {
                                hasChanges = true;
                            }
                        });

                        if (hasChanges) {
                            button.textContent = "Saving...";

                            const submitID = button.getAttribute("data-submit-id");
                            if (submitID) {
                                const hiddenSubmit = document.getElementById(submitID);
                                if (hiddenSubmit) {
                                    hiddenSubmit.click();
                                }
                            }
                        } else {
                            inputs.forEach((input) => {
                                input.setAttribute("readonly", "readonly");
                                if (input.tagName.toLowerCase() === "select") {
                                    input.setAttribute("tabindex", "-1");
                                }
                            });
                            button.textContent = "Edit";
                        }
                    }
                });
            });
        },
    };

    Drupal.behaviors.autoSubmitManagedFile = {
        attach: function (context) {
            const wrappers = once("auto-submit-watcher", ".auto-submit-file", context);

            wrappers.forEach((wrapper) => {
                const removeButton = wrapper.querySelector('input[name*="remove_button"]');

                if (removeButton) {
                    const targetButtonID = (wrapper.id + "-submit").replace(/--[A-Za-z0-9]*?-/gm, "-");
                    const targetButton = document.getElementById(targetButtonID);

                    if (targetButton) {
                        wrapper.style.opacity = "0.5";
                        wrapper.style.pointerEvents = "none";

                        targetButton.click();
                    }
                }
            });
        }
    };
})(Drupal, once);