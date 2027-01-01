/**
 * OOP DaisyUI confirmation dialog replacing native window.confirm calls.
 */
class ConfirmModal {
    constructor(dialog) {
        this.dialog = dialog;
        this.titleEl = dialog.querySelector("[data-confirm-title]");
        this.bodyEl = dialog.querySelector("[data-confirm-body]");
        this.okBtn = dialog.querySelector("[data-confirm-ok]");
        this.cancelBtn = dialog.querySelector("[data-confirm-cancel]");
        this.iconWrap = dialog.querySelector("[data-confirm-icon-wrap]");
        this.icons = {
            primary: dialog.querySelector('[data-confirm-icon="primary"]'),
            danger: dialog.querySelector('[data-confirm-icon="danger"]'),
            ok: dialog.querySelector('[data-confirm-icon="ok"]'),
        };
        this.resolver = null;
        this.trigger = null;

        this.bindEvents();
    }

    bindEvents() {
        this.okBtn?.addEventListener("click", () => this.finish(true));
        this.cancelBtn?.addEventListener("click", () => this.finish(false));
        this.dialog.addEventListener("cancel", (e) => {
            e.preventDefault();
            this.finish(false);
        });
        this.dialog.addEventListener("close", () => {
            if (this.resolver) {
                const resolve = this.resolver;
                this.resolver = null;
                resolve(false);
            }
        });
    }

    applyTone(tone) {
        const key = tone === "danger" || tone === "ok" ? tone : "primary";
        const wrapClasses = {
            primary: "flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-laut-600 text-white",
            danger: "flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-karang-600 text-white",
            ok: "flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-lamun-600 text-white",
        };
        const btnClasses = {
            primary: "d-btn h-11 min-h-0 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case hover:bg-laut-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600",
            danger: "d-btn h-11 min-h-0 rounded-lg border-0 bg-karang-600 px-4 text-sm font-semibold text-white normal-case hover:bg-karang-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-karang-600",
            ok: "d-btn h-11 min-h-0 rounded-lg border-0 bg-lamun-600 px-4 text-sm font-semibold text-white normal-case hover:bg-lamun-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-lamun-600",
        };

        if (this.iconWrap) this.iconWrap.className = wrapClasses[key];
        if (this.okBtn) this.okBtn.className = btnClasses[key];

        Object.entries(this.icons).forEach(([name, el]) => {
            if (el) el.classList.toggle("hidden", name !== key);
        });
    }

    ask({ title = "Konfirmasi Tindakan", body = "", okLabel = "Lanjutkan", cancelLabel = "Batal", tone = "primary", trigger = null }) {
        if (this.resolver) this.finish(false);

        this.trigger = trigger;
        if (this.titleEl) this.titleEl.textContent = title;
        if (this.bodyEl) this.bodyEl.textContent = body;
        if (this.okBtn) this.okBtn.textContent = okLabel;
        if (this.cancelBtn) this.cancelBtn.textContent = cancelLabel;
        this.applyTone(tone);

        return new Promise((resolve) => {
            this.resolver = resolve;
            this.dialog.showModal();
            if (tone === "danger") {
                this.cancelBtn?.focus();
            } else {
                this.okBtn?.focus();
            }
        });
    }

    fromButton(btn) {
        const tone =
            btn.dataset.confirmTone ||
            (btn.classList.contains("btn-danger")
                ? "danger"
                : btn.classList.contains("btn-ok")
                  ? "ok"
                  : "primary");

        const fallbackLabel = btn.textContent.replace(/\s+/g, " ").trim() || "Lanjutkan";
        return this.ask({
            title: btn.dataset.confirmTitle || "Konfirmasi Tindakan",
            body: btn.dataset.confirm || "",
            okLabel: btn.dataset.confirmOk || fallbackLabel,
            cancelLabel: btn.dataset.confirmCancel || "Batal",
            tone,
            trigger: btn,
        });
    }

    finish(confirmed) {
        const resolve = this.resolver;
        const trigger = this.trigger;
        this.resolver = null;
        this.trigger = null;

        if (this.dialog.open) this.dialog.close();
        if (!confirmed && trigger instanceof HTMLElement) {
            trigger.focus();
        }
        if (resolve) resolve(confirmed);
    }
}

document.addEventListener("DOMContentLoaded", () => {
    const dialog = document.querySelector("[data-confirm-modal]");
    if (dialog) {
        window.SipelabConfirm = new ConfirmModal(dialog);
    }
});
