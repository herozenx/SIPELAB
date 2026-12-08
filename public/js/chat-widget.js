/**
 * OOP chat widget handling polling, date dividers, online header popover, and 3 UI states.
 */
class ChatWidget {
    constructor(root) {
        this.root = root;
        this.list = root.querySelector("[data-chat-list]");
        this.messagesEl = root.querySelector("[data-chat-messages]") || this.list;
        this.form = root.querySelector("[data-chat-form]");
        this.input = this.form?.querySelector("textarea");
        this.tombol = this.form?.querySelector("[data-chat-kirim]");
        this.galat = this.form?.querySelector("[data-chat-error]");
        this.galatText = this.form?.querySelector("[data-chat-error-text]");
        this.retrySendBtn = this.form?.querySelector("[data-chat-retry-send]");
        this.loadingEl = root.querySelector("[data-chat-loading]");
        this.emptyEl = root.querySelector("[data-chat-kosong]");
        this.loadErrorEl = root.querySelector("[data-chat-load-error]");
        this.loadRetryBtn = root.querySelector("[data-chat-retry]");
        this.onlineHeaderEl = root.querySelector("[data-chat-online-header]");
        this.token = document.querySelector('meta[name="csrf-token"]')?.content || "";
        this.urlPesan = root.dataset.urlPesan;
        this.urlKirim = root.dataset.urlKirim;

        this.terakhir = 0;
        this.sibuk = false;
        this.awalSelesai = false;
        this.lastTanggalKey = null;
        this.pendingRetryText = "";
        this.popoverOpen = false;
        this.lastOnlineSig = "";
    }

    init() {
        if (!this.list || !this.form || !this.input || !this.tombol) return;

        this.form.addEventListener("submit", (e) => {
            e.preventDefault();
            this.kirimPesan();
        });

        this.input.addEventListener("keydown", (e) => {
            if (e.key === "Enter" && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                this.form.requestSubmit();
            }
        });

        this.input.addEventListener("input", () => {
            this.autoGrow();
            this.hideSendError();
        });

        this.loadRetryBtn?.addEventListener("click", () => {
            this.setBodyState("loading");
            this.tarik();
        });

        this.retrySendBtn?.addEventListener("click", () => {
            if (this.pendingRetryText) {
                this.kirimPesan(this.pendingRetryText);
            }
        });

        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && this.popoverOpen) {
                this.togglePopover(false, true);
            }
        });

        document.addEventListener("click", (e) => {
            if (!this.popoverOpen || !this.onlineHeaderEl) return;
            if (!this.onlineHeaderEl.contains(e.target)) {
                this.togglePopover(false, false);
            }
        });

        this.autoGrow();
        this.setBodyState("loading");
        this.tarik();

        this.timer = setInterval(() => {
            if (!document.hidden) this.tarik();
        }, 3000);

        document.addEventListener("visibilitychange", () => {
            if (!document.hidden) this.tarik();
        });
    }

    el(tag, cls, teks) {
        const n = document.createElement(tag);
        if (cls) n.className = cls;
        if (teks !== undefined) n.textContent = teks;
        return n;
    }

    autoGrow() {
        if (!this.input) return;
        this.input.style.height = "auto";
        const maxH = 128;
        const nextH = Math.min(this.input.scrollHeight, maxH);
        this.input.style.height = nextH + "px";
        this.input.style.overflowY = this.input.scrollHeight > maxH ? "auto" : "hidden";
    }

    dekatBawah() {
        return this.list.scrollHeight - this.list.scrollTop - this.list.clientHeight < 120;
    }

    keBawah() {
        this.list.scrollTop = this.list.scrollHeight;
    }

    setBodyState(state) {
        const isCentered = state !== "ready";
        this.list.classList.toggle("flex", isCentered);
        this.list.classList.toggle("items-center", isCentered);
        this.list.classList.toggle("justify-center", isCentered);

        if (this.loadingEl) this.loadingEl.classList.toggle("hidden", state !== "loading");
        if (this.emptyEl) this.emptyEl.classList.toggle("hidden", state !== "empty");
        if (this.loadErrorEl) this.loadErrorEl.classList.toggle("hidden", state !== "error");
        if (this.messagesEl && this.messagesEl !== this.list) {
            this.messagesEl.classList.toggle("hidden", state !== "ready");
        }
    }

    setSending(sending) {
        this.tombol.disabled = sending;
        this.tombol.setAttribute("aria-busy", sending ? "true" : "false");
        const iconSend = this.tombol.querySelector("[data-icon-send]");
        const iconSpin = this.tombol.querySelector("[data-icon-spin]");
        if (iconSend) iconSend.classList.toggle("hidden", sending);
        if (iconSpin) iconSpin.classList.toggle("hidden", !sending);
    }

    showSendError(msg, retryText = "") {
        this.pendingRetryText = retryText;
        if (!this.galat) return;
        if (this.galatText) this.galatText.textContent = msg;
        else this.galat.textContent = msg;
        if (this.retrySendBtn) {
            this.retrySendBtn.classList.toggle("hidden", !retryText);
        }
        this.galat.classList.remove("hidden");
    }

    hideSendError() {
        this.pendingRetryText = "";
        this.galat?.classList.add("hidden");
    }

    appendDateDivider(label) {
        if (!label) return;
        const wrap = this.el("div", "my-3 flex justify-center");
        wrap.setAttribute("role", "separator");
        const pill = this.el(
            "span",
            "rounded-full border border-kabut-200 bg-white px-3 py-0.5 text-[11px] font-semibold text-kabut-600 shadow-sm",
            label
        );
        wrap.append(pill);
        this.messagesEl.append(wrap);
    }

    tampil(m) {
        if (this.messagesEl.querySelector('[data-id="' + m.id + '"]')) return;

        this.setBodyState("ready");

        if (m.tanggal_key && m.tanggal_key !== this.lastTanggalKey) {
            this.appendDateDivider(m.tanggal_label || m.tanggal_key);
            this.lastTanggalKey = m.tanggal_key;
        }

        const baris = this.el(
            "div",
            "flex flex-col " + (m.saya ? "items-end" : "items-start")
        );
        baris.dataset.id = m.id;

        if (!m.saya) {
            const header = this.el("p", "mb-1 px-1 text-xs font-semibold text-laut-700");
            header.append(document.createTextNode(m.nama));
            if (m.jabatan) {
                header.append(
                    this.el("span", "font-normal text-kabut-600", " · " + m.jabatan)
                );
            }
            baris.append(header);
        }

        const bubble = this.el(
            "div",
            "max-w-[85%] rounded-2xl px-4 py-2.5 text-sm shadow-sm sm:max-w-[72%] " +
                (m.saya
                    ? "rounded-br-sm bg-laut-600 text-white"
                    : "rounded-bl-sm border border-kabut-200 bg-white text-tinta")
        );
        bubble.append(this.el("p", "whitespace-pre-line break-words leading-relaxed", m.isi));
        baris.append(bubble);

        const jamText = m.jam || m.waktu || "";
        if (jamText) {
            baris.append(
                this.el(
                    "span",
                    "num mt-1 px-1 text-[11px] text-kabut-500",
                    jamText
                )
            );
        }

        this.messagesEl.append(baris);
    }

    togglePopover(open, returnFocus = false) {
        if (!this.onlineHeaderEl) return;
        const btn = this.onlineHeaderEl.querySelector("[data-online-more-btn]");
        const pop = this.onlineHeaderEl.querySelector("[data-online-popover]");
        if (!btn || !pop) return;
        this.popoverOpen = open;
        pop.classList.toggle("hidden", !open);
        btn.setAttribute("aria-expanded", open ? "true" : "false");
        if (!open && returnFocus) btn.focus();
    }

    renderOnlineHeader(daftar) {
        if (!this.onlineHeaderEl) return;
        const sig = JSON.stringify(daftar.map((o) => [o.nama, o.jabatan]));
        if (sig === this.lastOnlineSig) return;
        this.lastOnlineSig = sig;
        this.popoverOpen = false;

        this.onlineHeaderEl.textContent = "";

        if (!daftar.length) {
            const wrap = this.el("div", "flex flex-col items-start gap-1 text-xs sm:items-end");
            const badge = this.el(
                "span",
                "inline-flex items-center gap-1.5 rounded-full border border-kabut-300 bg-kabut-100 px-2.5 py-0.5 font-semibold text-kabut-700"
            );
            badge.append(this.el("span", "h-2 w-2 rounded-full bg-kabut-400"), document.createTextNode("Tidak Ada Admin Online"));
            wrap.append(
                badge,
                this.el("span", "text-kabut-600", "Pesan tetap tersimpan dan akan dibalas")
            );
            this.onlineHeaderEl.append(wrap);
            return;
        }

        const wrap = this.el("div", "relative flex flex-wrap items-center gap-1.5");
        const maxTampil = 3;
        const tampilkan = daftar.slice(0, maxTampil);
        const sisa = daftar.slice(maxTampil);

        tampilkan.forEach((o) => {
            const pill = this.el(
                "span",
                "inline-flex items-center gap-1.5 rounded-full border border-lamun-200 bg-lamun-50 px-2.5 py-0.5 text-xs font-medium text-tinta"
            );
            pill.title = o.nama + (o.jabatan ? " · " + o.jabatan : "");
            pill.append(
                this.el("span", "h-2 w-2 shrink-0 rounded-full bg-lamun-500"),
                this.el("span", "max-w-[140px] truncate", o.nama)
            );
            wrap.append(pill);
        });

        if (sisa.length > 0) {
            const btn = this.el(
                "button",
                "inline-flex items-center rounded-full border border-kabut-300 bg-white px-2.5 py-0.5 text-xs font-semibold text-laut-700 transition-colors hover:bg-laut-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600",
                "+" + sisa.length + " lainnya"
            );
            btn.type = "button";
            btn.setAttribute("data-online-more-btn", "");
            btn.setAttribute("aria-haspopup", "true");
            btn.setAttribute("aria-expanded", "false");

            const pop = this.el(
                "div",
                "absolute right-0 top-full z-20 mt-2 hidden w-64 rounded-xl border border-kabut-200 bg-white p-3 shadow-lg"
            );
            pop.setAttribute("data-online-popover", "");
            pop.setAttribute("role", "dialog");
            pop.setAttribute("aria-label", "Daftar petugas online");

            pop.append(this.el("p", "mb-2 text-xs font-bold text-tinta", "Petugas online (" + daftar.length + ")"));
            const ul = this.el("ul", "max-h-52 space-y-2 overflow-y-auto");
            daftar.forEach((o) => {
                const li = this.el("li", "flex items-center gap-2 text-xs");
                li.append(this.el("span", "h-2 w-2 shrink-0 rounded-full bg-lamun-500"));
                const info = this.el("span", "min-w-0");
                info.append(
                    this.el("span", "block truncate font-semibold text-tinta", o.nama),
                    this.el("span", "block truncate text-kabut-600", o.jabatan)
                );
                li.append(info);
                ul.append(li);
            });
            pop.append(ul);

            btn.addEventListener("click", (e) => {
                e.stopPropagation();
                this.togglePopover(!this.popoverOpen, false);
            });

            wrap.append(btn, pop);
        }

        this.onlineHeaderEl.append(wrap);
    }

    tampilOnlineStaff(daftar) {
        document.querySelectorAll("[data-chat-online]").forEach((ul) => {
            ul.textContent = "";
            if (!daftar.length) {
                ul.append(this.el("li", "text-sm text-kabut-500", "Tidak ada."));
                return;
            }
            daftar.forEach((o) => {
                const li = this.el("li", "inline-flex items-center gap-2 rounded-full bg-kabut-100 py-1 pl-1 pr-3 text-xs");
                const teks = this.el("span", "");
                teks.append(this.el("span", "font-semibold", o.nama), document.createTextNode(" · " + o.jabatan));
                li.append(
                    this.el("span", "grid h-6 w-6 place-items-center rounded-full bg-laut-600 text-2xs font-bold text-white", o.inisial),
                    teks
                );
                ul.append(li);
            });
        });
    }

    updatePenggunaStatus(isOnline) {
        if (isOnline === null || isOnline === undefined) return;
        const po = document.querySelector("[data-chat-pengguna-online]");
        if (!po) return;
        const online = Boolean(isOnline);
        po.className =
            "inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs " +
            (online
                ? "border-lamun-200 bg-lamun-50 font-medium text-tinta"
                : "border-kabut-300 bg-kabut-100 font-semibold text-kabut-700");
        const dot = po.querySelector("[data-online-dot]");
        if (dot) {
            dot.className = "h-2 w-2 shrink-0 rounded-full " + (online ? "bg-lamun-500" : "bg-kabut-400");
        }
        const label = po.querySelector("[data-online-label]");
        if (label) label.textContent = online ? "Online" : "Offline";
        else po.textContent = online ? "Online" : "Offline";
    }

    async tarik() {
        if (this.sibuk) return;
        this.sibuk = true;
        try {
            const res = await fetch(this.urlPesan + "?setelah=" + this.terakhir, {
                headers: { Accept: "application/json" },
                credentials: "same-origin",
            });
            if (!res.ok || res.redirected) {
                if (!this.awalSelesai) this.setBodyState("error");
                return;
            }
            const d = await res.json();
            const awal = !this.awalSelesai;
            const tempel = awal || this.dekatBawah();

            d.pesan.forEach((m) => {
                this.tampil(m);
                this.terakhir = Math.max(this.terakhir, m.id);
            });

            if (awal && !d.pesan.length) {
                this.setBodyState("empty");
            }
            this.awalSelesai = true;

            if (tempel && d.pesan.length) this.keBawah();
            this.renderOnlineHeader(d.online || []);
            this.tampilOnlineStaff(d.online || []);

            this.updatePenggunaStatus(d.pengguna_online);
        } catch (_) {
            if (!this.awalSelesai) this.setBodyState("error");
        } finally {
            this.sibuk = false;
        }
    }

    async kirimPesan(overrideText) {
        const isi = (overrideText !== undefined ? overrideText : this.input.value).trim();
        if (!isi) return;

        this.setSending(true);
        this.hideSendError();

        try {
            const res = await fetch(this.urlKirim, {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": this.token,
                },
                body: JSON.stringify({ isi }),
            });

            if (res.ok) {
                const { pesan } = await res.json();
                this.tampil(pesan);
                this.awalSelesai = true;
                if (overrideText === undefined) {
                    this.input.value = "";
                    this.autoGrow();
                } else {
                    this.input.value = "";
                    this.autoGrow();
                }
                this.keBawah();
            } else {
                let msg = "Pesan gagal dikirim.";
                if (res.status === 419) {
                    msg = "Sesi berakhir. Muat ulang halaman lalu masuk kembali.";
                } else if (res.status === 429) {
                    msg = "Terlalu banyak pesan dalam waktu singkat. Tunggu sebentar.";
                } else {
                    try {
                        msg = (await res.json()).message || msg;
                    } catch (_) {
                        /* keep default message */
                    }
                }
                this.showSendError(msg, res.status === 419 ? "" : isi);
            }
        } catch (_) {
            this.showSendError("Tidak terhubung ke server. Periksa jaringan Anda.", isi);
        } finally {
            this.setSending(false);
            this.input.focus();
        }
    }
}

function initChatSearch() {
    const form = document.querySelector("[data-chat-search-form]");
    if (!form) return;
    const input = form.querySelector("[data-chat-search]");
    const clearBtn = form.querySelector("[data-chat-search-clear]");
    if (!input) return;

    let lastSubmitted = (input.dataset.initial || "").trim();
    let timer = null;

    const syncClearBtn = () => {
        if (!clearBtn) return;
        const hasVal = input.value.length > 0;
        clearBtn.classList.toggle("hidden", !hasVal);
        clearBtn.classList.toggle("inline-flex", hasVal);
    };

    input.addEventListener("input", () => {
        syncClearBtn();
        clearTimeout(timer);
        timer = setTimeout(() => {
            const val = input.value.trim();
            if (val !== lastSubmitted) {
                lastSubmitted = val;
                form.submit();
            }
        }, 450);
    });

    clearBtn?.addEventListener("click", () => {
        clearTimeout(timer);
        input.value = "";
        syncClearBtn();
        if (lastSubmitted !== "") {
            lastSubmitted = "";
            form.submit();
        } else {
            input.focus();
        }
    });

    syncClearBtn();
}

document.addEventListener("DOMContentLoaded", () => {
    const chatEl = document.querySelector("[data-chat]");
    if (chatEl) new ChatWidget(chatEl).init();
    initChatSearch();
});
