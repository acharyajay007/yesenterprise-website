"use strict";

const toggle = document.getElementById("menu-toggle");
const navigation = document.getElementById("nav");
toggle?.addEventListener("click", () => {
    const open = navigation.classList.toggle("open");
    toggle.setAttribute("aria-expanded", String(open));
});
document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && navigation?.classList.contains("open")) {
        navigation.classList.remove("open");
        toggle.setAttribute("aria-expanded", "false");
        toggle.focus();
    }
});

const product = document.getElementById("product");
const variant = document.getElementById("variant");
if (product && variant) {
    const updateVariants = () => {
        for (const option of variant.options) {
            if (!option.dataset.product) continue;
            option.disabled = option.dataset.product !== product.value;
            option.hidden = option.disabled;
        }

        if (variant.selectedOptions[0]?.disabled) variant.value = "";
    };
    product.addEventListener("change", updateVariants);
    updateVariants();
}

const filterPanel = document.querySelector(".catalogue-filter-panel");
if (filterPanel) {
    const compact = window.matchMedia("(max-width: 900px)");
    const updateFilterPanel = () => { filterPanel.open = !compact.matches; };
    updateFilterPanel();
    compact.addEventListener("change", updateFilterPanel);
    document.getElementById("sort").addEventListener("change", () => {
        document.getElementById("catalogue-filters").requestSubmit();
    });
}
