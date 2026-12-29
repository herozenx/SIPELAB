/* SILANTRO: interaksi ringan tanpa framework. Tidak ada script inline (CSP script-src 'self'). */
(() => {
    "use strict";
    const $ = (s, el = document) => el.querySelector(s);
    const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
    const rupiah = (n) => "Rp" + Math.round(n).toLocaleString("id-ID");

    // Navigasi samping di layar kecil: buka/tutup laci samping dengan animasi halus melalui class .is-open
    const nav = $("[data-nav]");
    const backdrop = $("[data-nav-backdrop]");
    const toggle = $("[data-nav-toggle]");
    const setNav = (open) => {
        if (!nav) return;
        nav.classList.toggle("is-open", open);
        backdrop?.classList.toggle("is-open", open);
        toggle?.setAttribute("aria-expanded", String(open));
        toggle?.setAttribute("aria-label", open ? "Tutup menu" : "Buka menu");
        $("[data-nav-open]", toggle)?.classList.toggle("hidden", open);
        $("[data-nav-close]", toggle)?.classList.toggle("hidden", !open);
    };
    toggle?.addEventListener("click", () =>
        setNav(!nav.classList.contains("is-open")),
    );
    backdrop?.addEventListener("click", () => setNav(false));
    document.addEventListener("keydown", (e) => {
        if (
            e.key === "Escape" &&
            toggle?.getAttribute("aria-expanded") === "true"
        )
            setNav(false);
    });

    // Menu atas halaman publik di HP
    const menu = $("[data-menu]");
    const menuBtn = $("[data-menu-toggle]");
    const setMenu = (open) => {
        if (!menu || !menuBtn) return;
        menu.classList.toggle("is-open", open);
        menu.setAttribute("aria-hidden", String(!open));
        menuBtn.setAttribute("aria-expanded", String(open));
        menuBtn.setAttribute("aria-label", open ? "Tutup menu" : "Buka menu");
        $("[data-menu-open]", menuBtn)?.classList.toggle("hidden", open);
        $("[data-menu-close]", menuBtn)?.classList.toggle("hidden", !open);
        if (open) menu.querySelector("a")?.focus();
        else menuBtn.focus();
    };
    menuBtn?.addEventListener("click", () =>
        setMenu(!menu.classList.contains("is-open")),
    );
    if (menu)
        $$("a", menu).forEach((a) =>
            a.addEventListener("click", () => setMenu(false)),
        );
    document.addEventListener("keydown", (e) => {
        if (
            e.key === "Escape" &&
            menuBtn?.getAttribute("aria-expanded") === "true"
        )
            setMenu(false);
    });

    // Baris tabel bisa diklik (tautan asli tetap ada untuk keyboard & pembaca layar)
    document.addEventListener("click", (e) => {
        const row = e.target.closest("tr[data-href]");
        if (
            !row ||
            e.target.closest("a, button, input, select, textarea, label")
        )
            return;
        if (e.metaKey || e.ctrlKey) window.open(row.dataset.href, "_blank");
        else window.location.href = row.dataset.href;
    });

    // Filter yang langsung terkirim saat diganti
    $$("[data-autosubmit]").forEach((el) =>
        el.addEventListener("change", () => el.form?.submit()),
    );

    // Pencarian otomatis langsung, dropdown custom seragam (auto-flip & navigasi keyboard), loading state, serta sinkronisasi riwayat Back/Forward
    const liveForm = $("[data-live-form]");
    if (liveForm) {
        const searchInput = $("[data-live-search]", liveForm);
        const clearBtn = $("[data-search-clear]", liveForm);
        const statusInput = $("[data-status-input]", liveForm);
        const gerakBerkurang = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        let activeController = null;
        let lastLoadedUrl = window.location.href;

        const sinkronTombolHapus = () => {
            if (!clearBtn || !searchInput) return;
            clearBtn.classList.toggle("hidden", searchInput.value.trim() === "");
        };

        const setLoading = (aktif) => {
            ["[data-permohonan-tabel]", "[data-permohonan-paginasi]"].forEach((sel) => {
                const el = $(sel);
                if (!el) return;
                el.classList.toggle("opacity-60", aktif);
                el.classList.toggle("pointer-events-none", aktif);
                el.setAttribute("aria-busy", String(aktif));
            });
        };

        // Menyesuaikan arah buka menu dropdown (ke bawah secara bawaan, membalik ke atas jika ruang bawah layar tidak mencukupi)
        const aturArahDropdown = (dd) => {
            const toggleBtn = $("[data-dropdown-toggle]", dd);
            const menu = $("[data-dropdown-menu]", dd);
            if (!toggleBtn || !menu) return;

            const rectToggle = toggleBtn.getBoundingClientRect();
            const tinggiMenu = menu.offsetHeight || 160;
            const ruangBawah = window.innerHeight - rectToggle.bottom;
            const ruangAtas = rectToggle.top;
            const bukaKeAtas = ruangBawah < tinggiMenu + 12 && ruangAtas > tinggiMenu + 12;

            menu.classList.toggle("top-full", !bukaKeAtas);
            menu.classList.toggle("mt-1.5", !bukaKeAtas);
            menu.classList.toggle("bottom-full", bukaKeAtas);
            menu.classList.toggle("mb-1.5", bukaKeAtas);
        };

        const tutupSemuaDropdown = (kecuali = null) => {
            $$("[data-custom-dropdown]").forEach((dd) => {
                if (dd === kecuali) return;
                const toggleBtn = $("[data-dropdown-toggle]", dd);
                const menu = $("[data-dropdown-menu]", dd);
                const chevron = $("[data-dropdown-chevron]", dd);
                toggleBtn?.setAttribute("aria-expanded", "false");
                menu?.classList.add("invisible", "opacity-0");
                chevron?.classList.remove("rotate-180");
            });
        };

        const bukaDropdown = (dd, fokusTerpilih = false) => {
            const toggleBtn = $("[data-dropdown-toggle]", dd);
            const menu = $("[data-dropdown-menu]", dd);
            const chevron = $("[data-dropdown-chevron]", dd);
            if (!toggleBtn || !menu) return;

            tutupSemuaDropdown(dd);
            aturArahDropdown(dd);
            toggleBtn.setAttribute("aria-expanded", "true");
            menu.classList.remove("invisible", "opacity-0");
            chevron?.classList.add("rotate-180");

            if (fokusTerpilih) {
                const terpilih = $("[data-dropdown-option][aria-selected='true']", dd) || $("[data-dropdown-option]", dd);
                terpilih?.focus();
            }
        };

        const sinkronStatusOpsiDropdown = (dd, nilaiAktif) => {
            const hiddenInput = $("[data-dropdown-input]", dd);
            const labelEl = $("[data-dropdown-label]", dd);
            const opts = $$("[data-dropdown-option]", dd);
            let teksTerpilih = hiddenInput?.dataset.defaultLabel ?? "";

            opts.forEach((opt) => {
                const aktif = (opt.dataset.dropdownOption ?? "") === nilaiAktif;
                opt.setAttribute("aria-selected", String(aktif));
                opt.classList.toggle("bg-kabut-100", aktif);
                opt.classList.toggle("font-semibold", aktif);
                $("[data-dropdown-check]", opt)?.classList.toggle("opacity-0", !aktif);
                if (aktif) teksTerpilih = opt.dataset.dropdownText ?? teksTerpilih;
            });

            if (hiddenInput) hiddenInput.value = nilaiAktif;
            if (labelEl) labelEl.textContent = teksTerpilih;
        };

        // Menjaga nilai input & dropdown tetap selaras ketika pengguna menekan tombol Back/Forward browser
        const sinkronFormDariUrl = (targetUrl) => {
            const params = new URL(targetUrl, window.location.origin).searchParams;
            if (searchInput) {
                searchInput.value = params.get("cari") ?? "";
                sinkronTombolHapus();
            }
            if (statusInput) statusInput.value = params.get("status") ?? "";

            const faseDd = $("[data-fase-dropdown]", liveForm);
            const urutDd = $("[data-urut-dropdown]", liveForm);
            const perPageDd = $("[data-perpage-dropdown]");
            if (faseDd) sinkronStatusOpsiDropdown(faseDd, params.get("fase") ?? "");
            if (urutDd) sinkronStatusOpsiDropdown(urutDd, params.get("urut") ?? "terbaru");
            if (perPageDd) sinkronStatusOpsiDropdown(perPageDd, params.get("per_halaman") ?? "10");
        };

        const muatUrl = async (targetUrl, opsi = {}) => {
            const { modeRiwayat = "replace", gulirAtas = false } = opsi;
            if (targetUrl === lastLoadedUrl && modeRiwayat !== "pop") return;

            if (activeController) activeController.abort();
            const controller = new AbortController();
            activeController = controller;
            setLoading(true);

            try {
                const res = await fetch(targetUrl, {
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    signal: controller.signal,
                });
                if (!res.ok) throw new Error("HTTP " + res.status);
                const html = await res.text();
                if (controller !== activeController) return;

                const doc = new DOMParser().parseFromString(html, "text/html");
                ["[data-permohonan-tabel]", "[data-permohonan-paginasi]", "[data-permohonan-count]"].forEach((sel) => {
                    const baru = $(sel, doc);
                    const lama = $(sel);
                    if (baru && lama) lama.innerHTML = baru.innerHTML;
                });

                lastLoadedUrl = targetUrl;
                if (modeRiwayat === "push") {
                    window.history.pushState({ permohonanUrl: targetUrl }, "", targetUrl);
                } else if (modeRiwayat === "replace") {
                    window.history.replaceState({ permohonanUrl: targetUrl }, "", targetUrl);
                }

                if (gulirAtas) {
                    const card = $("[data-permohonan-card]");
                    card?.scrollIntoView({ behavior: gerakBerkurang ? "auto" : "smooth", block: "start" });
                }
            } catch (err) {
                if (err.name !== "AbortError") window.location.assign(targetUrl);
            } finally {
                if (controller === activeController) setLoading(false);
            }
        };

        const muatPermohonan = () => {
            const url = new URL(liveForm.getAttribute("action") || window.location.pathname, window.location.origin);
            const data = new FormData(liveForm);
            for (const [k, v] of data.entries()) {
                const nilai = String(v).trim();
                if (nilai !== "") url.searchParams.set(k, nilai);
            }
            muatUrl(url.toString(), { modeRiwayat: "replace" });
        };

        searchInput?.addEventListener("input", () => {
            sinkronTombolHapus();
            muatPermohonan();
        });

        clearBtn?.addEventListener("click", () => {
            if (!searchInput) return;
            searchInput.value = "";
            sinkronTombolHapus();
            searchInput.focus();
            muatPermohonan();
        });

        // Delegasi klik global agar semua dropdown custom dan tautan halaman tetap berfungsi setelah pembaruan AJAX
        document.addEventListener("click", (e) => {
            const toggleBtn = e.target.closest("[data-dropdown-toggle]");
            if (toggleBtn) {
                const dd = toggleBtn.closest("[data-custom-dropdown]");
                const sedangBuka = toggleBtn.getAttribute("aria-expanded") === "true";
                if (sedangBuka) tutupSemuaDropdown();
                else bukaDropdown(dd, false);
                return;
            }

            const optBtn = e.target.closest("[data-dropdown-option]");
            if (optBtn) {
                const dd = optBtn.closest("[data-custom-dropdown]");
                const nilaiBaru = optBtn.dataset.dropdownOption ?? "";
                // Mengganti fase di dropdown Tahapan akan membersihkan filter status tunggal dari beranda
                if (dd?.hasAttribute("data-fase-dropdown") && statusInput) {
                    statusInput.value = "";
                }
                sinkronStatusOpsiDropdown(dd, nilaiBaru);
                tutupSemuaDropdown();
                muatPermohonan();
                return;
            }

            const pageLink = e.target.closest("[data-page-link]");
            if (pageLink && $("[data-permohonan-paginasi]")?.contains(pageLink)) {
                e.preventDefault();
                muatUrl(pageLink.href, { modeRiwayat: "push", gulirAtas: true });
                return;
            }

            if (!e.target.closest("[data-custom-dropdown]")) tutupSemuaDropdown();
        });

        // Navigasi keyboard (ArrowUp, ArrowDown, Home, End, Escape) untuk aksesibilitas dropdown custom
        document.addEventListener("keydown", (e) => {
            const aktifDd = e.target.closest?.("[data-custom-dropdown]");
            if (e.key === "Escape") {
                const ddTerbuka = $("[data-custom-dropdown] [data-dropdown-toggle][aria-expanded='true']")?.closest("[data-custom-dropdown]");
                if (ddTerbuka) {
                    tutupSemuaDropdown();
                    $("[data-dropdown-toggle]", ddTerbuka)?.focus();
                }
                return;
            }

            if (!aktifDd || !["ArrowDown", "ArrowUp", "Home", "End"].includes(e.key)) return;
            e.preventDefault();

            const toggleBtn = $("[data-dropdown-toggle]", aktifDd);
            const opts = $$("[data-dropdown-option]", aktifDd);
            if (!opts.length) return;

            if (toggleBtn?.getAttribute("aria-expanded") !== "true") {
                bukaDropdown(aktifDd, true);
                return;
            }

            const idx = opts.indexOf(document.activeElement);
            let targetIdx = 0;
            if (e.key === "ArrowDown") targetIdx = idx >= 0 ? (idx + 1) % opts.length : 0;
            else if (e.key === "ArrowUp") targetIdx = idx >= 0 ? (idx - 1 + opts.length) % opts.length : opts.length - 1;
            else if (e.key === "End") targetIdx = opts.length - 1;

            opts[targetIdx]?.focus();
        });

        window.addEventListener("popstate", () => {
            const targetUrl = window.location.href;
            sinkronFormDariUrl(targetUrl);
            muatUrl(targetUrl, { modeRiwayat: "pop" });
        });

        liveForm.addEventListener("submit", (e) => {
            e.preventDefault();
            muatPermohonan();
        });
    }

  // Tampilkan/sembunyikan kata sandi (delegasi agar berlaku untuk kartu operator dinamis)
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-toggle-password]');
    if (!btn) return;
    const input = document.getElementById(btn.dataset.togglePassword);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    btn.querySelector('[data-eye-open]')?.classList.toggle('hidden', show);
    btn.querySelector('[data-eye-closed]')?.classList.toggle('hidden', !show);
  });

    // Validasi autentikasi (daftar & masuk) dimulai setelah pengguna mencoba mengirim formulir.
    $$("[data-register-form], [data-login-form]").forEach((authForm) => {
        const isLogin = authForm.hasAttribute("data-login-form");
        let submitted = false;
        const clearError = (field) => {
            field.classList.remove("is-invalid");
            field.removeAttribute("aria-invalid");
            field
                .closest("[data-field]")
                ?.querySelector(`[data-error-icon="${field.id}"]`)
                ?.classList.add("hidden");
            field
                .closest("[data-field]")
                ?.querySelector(`[data-field-error="${field.id}"]`)
                ?.classList.add("hidden");
            field
                .closest("[data-field]")
                ?.querySelector(`[data-field-error="${field.id}"]`)
                ?.replaceChildren();
            field
                .closest("[data-phone-box]")
                ?.classList.remove("phone-invalid");
        };

        const setError = (field, message) => {
            field.classList.remove("is-valid");
            field.classList.add("is-invalid");
            field.setAttribute("aria-invalid", "true");
            field
                .closest("[data-field]")
                ?.querySelector(`[data-error-icon="${field.id}"]`)
                ?.classList.remove("hidden");
            field.closest("[data-phone-box]")?.classList.add("phone-invalid");
            const error = field
                .closest("[data-field]")
                ?.querySelector(`[data-field-error="${field.id}"]`);
            if (error) {
                error.textContent = message;
                error.classList.remove("hidden");
                error.setAttribute("role", "alert");
                field.setAttribute(
                    "aria-describedby",
                    error.id || `${field.id}-error`,
                );
                if (!error.id) error.id = `${field.id}-error`;
            }
        };

    const openOperatorCard = (field) => {
      const blok = field.closest('[data-operator-item]');
      if (!blok) return;
      const btn = $('[data-operator-toggle]', blok);
      const detail = $('[data-operator-detail]', blok);
      if (!btn || !detail) return;
      detail.classList.remove('is-closed');
      btn.setAttribute('aria-expanded', 'true');
      $('[data-operator-chevron]', blok)?.classList.add('rotate-180');
      const sub = $('[data-operator-subtitle]', blok);
      if (sub) {
        sub.textContent = 'Isi data akses masuk operator';
        sub.classList.remove('text-karang-700', 'font-medium');
        sub.classList.add('text-kabut-600');
      }
      // Paksa hitung ulang style agar elemen langsung bisa difokuskan setelah dibuka.
      void detail.offsetHeight;
    };

        const validateField = (field) => {
            clearError(field);
            if (field.type === "checkbox") return true;
            const value = field.value.trim();
            let message = "";

      if (field.required && value === '') {
        message = 'Wajib diisi.';
      } else if (field.id === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
        message = 'Masukkan format email yang benar.';
      } else if (!isLogin) {
        if ((field.id === 'nama' || field.name.endsWith('[nama]')) && value.length < 3) {
          message = 'Minimal 3 karakter.';
        } else if (field.id === 'instansi' && value.length < 2) {
          message = 'Minimal 2 karakter.';
        } else if (field.id === 'telepon') {
          const digits = value.replace(/\D/g, '');
          if (digits.length < 8) message = 'Masukkan nomor telepon yang lengkap.';
        } else if (field.name.endsWith('[telepon]') && value !== '' && !/^[0-9+\-\s]{8,20}$/.test(value)) {
          message = 'Nomor HP 8 sampai 20 digit.';
        } else if (field.id === 'password') {
          if (value.length < 8) message = 'Minimal 8 karakter.';
          else if (!/[A-Z]/.test(value)) message = 'Gunakan sedikitnya satu huruf besar.';
          else if (!/[a-z]/.test(value)) message = 'Gunakan sedikitnya satu huruf kecil.';
          else if (!/[0-9]/.test(value)) message = 'Gunakan sedikitnya satu angka.';
        } else if (field.id === 'password_confirmation') {
          const password = authForm.querySelector('#password')?.value || '';
          if (value !== password) message = 'Kata sandi tidak cocok.';
        } else if (field.id === 'alamat' && value.length < 5) {
          message = 'Tulis alamat lengkap.';
        } else if (field.name.endsWith('[pt]') && value.length === 1) {
          message = 'Minimal 2 karakter.';
        } else if (field.name.endsWith('[alamat_pt]') && value.length < 5
          && (value !== '' || field.closest('[data-operator-item]')?.querySelector('input[name$="[pt]"]')?.value.trim())) {
          message = 'Tulis alamat lengkap PT operator.';
        } else if (field.name.endsWith('[nik]') && !/^\d{16}$/.test(value)) {
          message = 'NIK terdiri dari 16 angka.';
        } else if (field.name.endsWith('[email]')) {
          if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
            message = 'Masukkan format email yang benar.';
          } else {
            const lower = value.toLowerCase();
            const adminEmail = (authForm.querySelector('#email')?.value || '').trim().toLowerCase();
            const otherOps = $$('[data-operator-email]', authForm).filter((el) => el !== field && el.value.trim().toLowerCase() === lower);
            if ((adminEmail && lower === adminEmail) || otherOps.length) {
              message = 'Email harus berbeda dari akun admin dan operator lain.';
            }
          }
        } else if (field.name.endsWith('[password]') && (value.length < 8 || !/[A-Z]/.test(value) || !/[a-z]/.test(value) || !/[0-9]/.test(value))) {
          message = 'Minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.';
        }
      }

            if (message) setError(field, message);
            return message === "";
        };

        // Dibaca ulang setiap kali: blok operator bisa ditambah/dihapus.
        const fields = () =>
            Array.from(
                authForm.querySelectorAll('input[name]:not([type="hidden"])'),
            );
        authForm.addEventListener("focusout", (e) => {
            if (submitted && e.target.matches("input[name]"))
                validateField(e.target);
        });
        const agreeBox = authForm.querySelector("[data-agree-checkbox]");
        const submitBtn = authForm.querySelector("[data-submit-button]");
        const syncAgree = () => {
            if (agreeBox && submitBtn) submitBtn.disabled = !agreeBox.checked;
        };
        if (agreeBox) {
            agreeBox.addEventListener("change", syncAgree);
            syncAgree();
        }
        authForm.addEventListener("input", (e) => {
            const field = e.target;
            if (!field.matches("input[name]")) return;
            if (submitted && field.getAttribute("aria-invalid") === "true")
                validateField(field);
            if (
                !isLogin &&
                submitted &&
                field.id === "password" &&
                authForm
                    .querySelector("#password_confirmation")
                    ?.getAttribute("aria-invalid") === "true"
            ) {
                validateField(authForm.querySelector("#password_confirmation"));
            }
        });

        authForm.addEventListener("submit", (event) => {
            submitted = true;
            let firstInvalid = null;
            fields().forEach((field) => {
                if (!validateField(field)) {
                    openOperatorCard(field);
                    if (!firstInvalid) firstInvalid = field;
                }
            });

            if (firstInvalid) {
                event.preventDefault();
                firstInvalid.focus({ preventScroll: true });
                firstInvalid.scrollIntoView({
                    block: "center",
                    behavior: window.matchMedia(
                        "(prefers-reduced-motion: reduce)",
                    ).matches
                        ? "auto"
                        : "smooth",
                });
                return;
            }

            const button = authForm.querySelector("[data-submit-button]");
            if (button) {
                button.disabled = true;
                button.setAttribute("aria-busy", "true");
                button.classList.add("cursor-not-allowed", "opacity-70");
            }
            const loading = document.querySelector("[data-auth-loading]");
            if (loading) {
                loading.classList.add("is-open");
                loading.setAttribute("aria-hidden", "false");
            }
        });

        window.addEventListener("pageshow", () => {
            const loading = document.querySelector("[data-auth-loading]");
            if (loading) {
                loading.classList.remove("is-open");
                loading.setAttribute("aria-hidden", "true");
            }
            if (submitBtn) {
                submitBtn.removeAttribute("aria-busy");
                submitBtn.classList.remove("cursor-not-allowed", "opacity-70");
                submitBtn.disabled = agreeBox ? !agreeBox.checked : false;
            }
        });

        requestAnimationFrame(() => {
            const serverFields = Array.from(
                authForm.querySelectorAll("[data-server-error]"),
            );
            serverFields.forEach((serverField) => {
                openOperatorCard(serverField);
                setError(
                    serverField,
                    serverField.dataset.serverError || "Periksa isian ini.",
                );
            });
            if (serverFields.length) {
                serverFields[0].focus({ preventScroll: true });
                serverFields[0].scrollIntoView({
                    block: "center",
                    behavior: window.matchMedia(
                        "(prefers-reduced-motion: reduce)",
                    ).matches
                        ? "auto"
                        : "smooth",
                });
            }
        });
    });

    // Tutup banner notifikasi statis (mis. notifikasi setelah keluar di halaman masuk).
    document.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-inline-dismiss]");
        if (btn) btn.closest("[data-inline-banner]")?.remove();
    });

    // Indikator ringkas syarat kata sandi (x / centang) dan status cocok saat konfirmasi sesuai.
    const updatePasswordChecklist = (input) => {
        if (!input?.id) return;
        const box = document.querySelector(`[data-password-checklist="${input.id}"]`);
        if (!box) return;
        const v = input.value;
        const rules = {
            len: v.length >= 8,
            case: /[A-Z]/.test(v) && /[a-z]/.test(v),
            num: /[0-9]/.test(v),
        };
        let met = 0;
        Object.entries(rules).forEach(([key, ok]) => {
            if (ok) met += 1;
            const row = box.querySelector(`[data-pw-rule="${key}"]`);
            if (!row) return;
            row.classList.toggle("text-lamun-700", ok);
            row.classList.toggle("font-medium", ok);
            row.classList.toggle("text-karang-600", !ok);
            row.querySelector("[data-pw-pending]")?.classList.toggle("hidden", ok);
            row.querySelector("[data-pw-ok]")?.classList.toggle("hidden", !ok);
        });
        const hasErr = input.getAttribute("aria-invalid") === "true";
        input.classList.toggle("is-valid", v.length > 0 && met === 3 && !hasErr);
    };

    const updatePasswordMatch = (confirmInput) => {
        if (!confirmInput?.dataset.passwordConfirmFor) return;
        const target = document.getElementById(confirmInput.dataset.passwordConfirmFor);
        const statusEl = document.querySelector(`[data-password-match="${confirmInput.id}"]`);
        if (!target || !statusEl) return;
        const c = confirmInput.value;
        const p = target.value;
        const hasErr = confirmInput.getAttribute("aria-invalid") === "true";
        const match = p !== "" && c !== "" && c === p && !hasErr;

        confirmInput.classList.toggle("is-valid", match);
        if (!match) {
            statusEl.classList.add("hidden");
            statusEl.classList.remove("flex");
            statusEl.replaceChildren();
            return;
        }

        statusEl.classList.remove("hidden");
        statusEl.classList.add("flex", "text-lamun-700");

        const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
        svg.setAttribute("viewBox", "0 0 16 16");
        svg.setAttribute("class", "h-3.5 w-3.5 shrink-0");
        svg.setAttribute("fill", "none");
        svg.setAttribute("stroke", "currentColor");
        svg.setAttribute("stroke-width", "1.8");
        svg.setAttribute("stroke-linecap", "round");
        svg.setAttribute("stroke-linejoin", "round");
        svg.setAttribute("aria-hidden", "true");
        const path = document.createElementNS("http://www.w3.org/2000/svg", "path");
        path.setAttribute("d", "M3 8.5 6.5 12 13 4.5");
        svg.appendChild(path);

        const text = document.createElement("span");
        text.textContent = "Kata sandi cocok";
        statusEl.replaceChildren(svg, text);
    };

    document.addEventListener("input", (e) => {
        const el = e.target;
        if (el.matches("[data-password-input]")) {
            updatePasswordChecklist(el);
            $$(`[data-password-confirm-for="${el.id}"]`).forEach(updatePasswordMatch);
        } else if (el.matches("[data-password-confirm-for]")) {
            updatePasswordMatch(el);
        }
    });

    // Snackbar sementara dengan jeda saat disentuh/difokus.
    $$("[data-snackbar]").forEach((bar) => {
        const duration = Math.max(
            2000,
            Number(bar.dataset.snackbarDuration || 4500),
        );
        const reduced = window.matchMedia(
            "(prefers-reduced-motion: reduce)",
        ).matches;
        let timer = null;

        const close = () => {
            clearTimeout(timer);
            bar.classList.add("opacity-0", "-translate-y-2");
            window.setTimeout(() => bar.remove(), reduced ? 0 : 300);
        };
        const startTimer = () => {
            clearTimeout(timer);
            timer = window.setTimeout(close, duration);
        };

        requestAnimationFrame(() =>
            bar.classList.remove("opacity-0", "-translate-y-2"),
        );
        startTimer();

        bar.addEventListener("mouseenter", () => clearTimeout(timer));
        bar.addEventListener("mouseleave", startTimer);
        bar.addEventListener("focusin", () => clearTimeout(timer));
        bar.addEventListener("focusout", startTimer);
        $("[data-snackbar-close]", bar)?.addEventListener("click", close);
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && bar.isConnected) close();
        });
    });

  // Kartu operator perusahaan: tambah, buka/tutup accordion, dan hapus dengan konfirmasi bila sudah terisi.
  $$("[data-ulang-daftar]").forEach((daftar) => {
    const nama = daftar.dataset.ulangDaftar;
    const tpl = $(`[data-ulang-template="${nama}"]`);
    const tambahBtns = $$(`[data-ulang-tambah="${nama}"]`);
    const section = daftar.closest("[data-operator-section]");
    const emptyBox = section ? $("[data-operator-empty]", section) : null;
    const footerBox = section ? $("[data-operator-footer]", section) : null;
    const counterEl = section ? $("[data-operator-counter]", section) : null;
    const limitEl = section ? $("[data-operator-limit]", section) : null;
    const modal = $("[data-operator-modal]");
    const modalName = modal ? $("[data-operator-modal-name]", modal) : null;
    const modalCancels = modal ? $$("[data-operator-modal-cancel]", modal) : [];
    const modalConfirm = modal ? $("[data-operator-modal-confirm]", modal) : null;
    const maks = Number(daftar.dataset.maks || 10);
    const reduced = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    let berikut = Number(daftar.dataset.berikut) || 0;
    let pendingDelete = null;

    const syncSummary = (blok, index) => {
      const titleEl = $("[data-operator-title]", blok);
      const subEl = $("[data-operator-subtitle]", blok);
      const toggleBtn = $("[data-operator-toggle]", blok);
      const emailVal = ($("[data-operator-email]", blok)?.value || "").trim();
      const isOpen = toggleBtn?.getAttribute("aria-expanded") === "true";
      const hasErr = Boolean(blok.querySelector('[aria-invalid="true"]'));

      if (titleEl) titleEl.textContent = `Operator ${index + 1}`;
      if (subEl) {
        subEl.classList.toggle("text-karang-700", !isOpen && hasErr);
        subEl.classList.toggle("font-medium", !isOpen && hasErr);
        subEl.classList.toggle("text-kabut-600", isOpen || !hasErr);
        if (isOpen) subEl.textContent = "Isi data akses masuk operator";
        else if (hasErr) subEl.textContent = "Periksa isian yang ditandai";
        else subEl.textContent = emailVal || "Ketuk untuk melengkapi data";
      }
    };

    const setOpen = (blok, open) => {
      const toggleBtn = $("[data-operator-toggle]", blok);
      const detail = $("[data-operator-detail]", blok);
      const chevron = $("[data-operator-chevron]", blok);
      if (!toggleBtn || !detail) return;
      detail.classList.toggle("is-closed", !open);
      toggleBtn.setAttribute("aria-expanded", String(open));
      chevron?.classList.toggle("rotate-180", open);
      const idx = $$("[data-ulang]", daftar).indexOf(blok);
      syncSummary(blok, Math.max(0, idx));
    };

    const upd = () => {
      const blok = $$("[data-ulang]", daftar);
      const count = blok.length;
      blok.forEach((b, i) => {
        const no = $("[data-ulang-no]", b);
        if (no) no.textContent = i + 1;
        $("[data-ulang-hapus]", b)?.setAttribute("aria-label", `Hapus operator ${i + 1}`);
        syncSummary(b, i);
      });
      tambahBtns.forEach((btn) => { btn.disabled = count >= maks; });
      if (emptyBox) emptyBox.hidden = count > 0;
      daftar.hidden = count === 0;
      if (footerBox) footerBox.hidden = count === 0;
      if (counterEl) {
        counterEl.textContent = `${count}/${maks}`;
        counterEl.classList.toggle("hidden", count === 0);
      }
      if (limitEl) limitEl.classList.toggle("hidden", count < maks);
    };

    const removeCard = (blok, index) => {
      const finalize = () => {
        blok.remove();
        upd();
        const remaining = $$("[data-ulang]", daftar);
        if (remaining.length) $("[data-operator-toggle]", remaining[Math.min(index, remaining.length - 1)])?.focus();
        else $("[data-operator-empty] [data-ulang-tambah]")?.focus();
      };
      if (reduced()) { finalize(); return; }
      blok.classList.add("is-leaving");
      window.setTimeout(finalize, 180);
    };

    const closeModal = (restoreFocus = true) => {
      if (!modal) return;
      modal.classList.remove("is-open");
      modal.setAttribute("aria-hidden", "true");
      if (restoreFocus && pendingDelete?.trigger) pendingDelete.trigger.focus();
      pendingDelete = null;
    };

    const openModal = (blok, index, label, trigger) => {
      if (!modal) { removeCard(blok, index); return; }
      pendingDelete = { blok, index, trigger };
      if (modalName) modalName.textContent = label;
      modal.classList.add("is-open");
      modal.setAttribute("aria-hidden", "false");
      modalCancels[modalCancels.length - 1]?.focus();
    };

    tambahBtns.forEach((btn) => btn.addEventListener("click", () => {
      const current = $$("[data-ulang]", daftar);
      if (!tpl || current.length >= maks) return;
      // Tutup kartu sebelumnya yang tidak bermasalah agar fokus tetap di satu kartu aktif.
      current.forEach((b) => {
        if (!b.querySelector('[aria-invalid="true"]')) setOpen(b, false);
      });
      const wrap = document.createElement("div");
      wrap.innerHTML = tpl.innerHTML.replaceAll("__i__", String(berikut++));
      const blok = wrap.firstElementChild;
      if (!reduced()) blok.classList.add("is-entering");
      daftar.appendChild(blok);
      upd();
      setOpen(blok, true);
      requestAnimationFrame(() => blok.classList.remove("is-entering"));
      $("[data-operator-nama]", blok)?.focus();
    }));

    daftar.addEventListener("click", (e) => {
      const hapus = e.target.closest("[data-ulang-hapus]");
      if (hapus) {
        const blok = hapus.closest("[data-ulang]");
        const items = $$("[data-ulang]", daftar);
        const index = items.indexOf(blok);
        const hasValue = $$("input", blok).some((inp) => inp.value.trim() !== "");
        const label = `Operator ${index + 1}`;
        if (hasValue) openModal(blok, index, label, hapus);
        else removeCard(blok, index);
        return;
      }

      const toggleBtn = e.target.closest("[data-operator-toggle]");
      if (toggleBtn) {
        const blok = toggleBtn.closest("[data-ulang]");
        setOpen(blok, toggleBtn.getAttribute("aria-expanded") !== "true");
      }
    });

    daftar.addEventListener("input", (e) => {
      if (!e.target.matches("[data-operator-nama], [data-operator-email]")) return;
      const blok = e.target.closest("[data-ulang]");
      if (!blok) return;
      const idx = $$("[data-ulang]", daftar).indexOf(blok);
      syncSummary(blok, Math.max(0, idx));
    });

    modalCancels.forEach((btn) => btn.addEventListener("click", () => closeModal(true)));
    modal?.addEventListener("click", (e) => {
      if (e.target === modal) closeModal(true);
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && modal?.classList.contains("is-open")) closeModal(true);
    });
    modalConfirm?.addEventListener("click", () => {
      if (!pendingDelete) return;
      const { blok, index } = pendingDelete;
      closeModal(false);
      removeCard(blok, index);
    });

    upd();
  });

    // Bagian form yang muncul sesuai pilihan radio atau centang (mis. valid / tolak)
    $$("form").forEach((form) => {
        const radios = $$("input[data-reveal]", form);
        if (!radios.length) return;
        const sync = () => {
            // Urutan dokumen: blok luar dulu, jadi pilihan di dalam blok tersembunyi (disabled) tidak dihitung.
            $$("[data-reveal-target]", form).forEach((el) => {
                const on = radios.some(
                    (r) => r.checked && !r.disabled && r.dataset.reveal === el.dataset.revealTarget,
                );
                el.hidden = !on;
                $$("input, textarea, select", el).forEach((f) => {
                    f.disabled = !on;
                });
            });
        };
        radios.forEach((r) => r.addEventListener("change", sync));
        sync();
    });


    // Field yang muncul sesuai pilihan select (mis. lab untuk petugas)
    $$("[data-reveal-select]").forEach((sel) => {
        const form = sel.form;
        const sync = () =>
            $$("[data-reveal-when]", form).forEach((el) => {
                const on = el.dataset.revealWhen.split(" ").includes(sel.value);
                el.hidden = !on;
                $$("input, select", el).forEach((f) => {
                    f.disabled = !on;
                });
            });
        sel.addEventListener("change", sync);
        sync();
    });

    // Cek berkas sebelum diunggah: jumlah & ukuran (kecuali komponen [data-file-upload])
    $$("input[type=file][data-max-size]").forEach((input) => {
        if (input.closest("[data-file-upload]")) return;
        input.addEventListener("change", () => {
            const maxFiles = Number(input.dataset.maxFiles || 1);
            const maxSize = Number(input.dataset.maxSize);
            let msg = "";
            if (input.files.length > maxFiles)
                msg = `Pilih paling banyak ${maxFiles} berkas.`;
            else if (Array.from(input.files).some((f) => f.size > maxSize))
                msg = "Ada berkas yang lebih dari 5 MB.";
            else if (
                Array.from(input.files).some(
                    (f) => !/\.(pdf|jpe?g|png)$/i.test(f.name),
                )
            )
                msg = "Format berkas harus PDF, JPG, atau PNG.";
            input.setCustomValidity(msg);
            if (msg) {
                input.reportValidity();
                input.value = "";
                input.setCustomValidity("");
            }
        });
    });

    // Perkiraan tagihan di form pengajuan
    // Perkiraan tagihan: tarif tiap parameter terpilih × jumlah pengujian + biaya administrasi.
    // Beberapa produk dalam satu permohonan: tiap blok [data-produk] punya jumlah sampel & parameter sendiri.
    const est = $("[data-estimasi]");
    if (est) {
        const adm = Number(est.dataset.admin);
        const daftar = $("[data-produk-daftar]");
        const tpl = $("[data-produk-template]");
        const tombolTambah = $("[data-produk-tambah]");
        const maks = Number(daftar?.dataset.maks || 10);
        const upd = () => {
            let total = 0;
            let n = 0;
            $$("input[data-param]").forEach((cb) => {
                const qty = $("[data-param-jumlah]", cb.closest("li"));
                if (qty) qty.disabled = !cb.checked;
                if (!cb.checked) return;
                n += 1;
                const j = Math.max(
                    1,
                    Math.min(500, parseInt(qty?.value, 10) || 1),
                );
                total += Number(cb.dataset.tarif) * j;
            });
            const blok = daftar ? $$("[data-produk]", daftar) : [];
            blok.forEach((b, i) => {
                const no = $("[data-produk-no]", b);
                if (no) no.textContent = i + 1;
                $("[data-produk-hapus]", b)?.classList.toggle(
                    "hidden",
                    blok.length < 2,
                );
            });
            if (tombolTambah) tombolTambah.disabled = blok.length >= maks;
            const np = $("[data-estimasi-produk]", est);
            if (np) np.textContent = blok.length || 1;
            $("[data-estimasi-n]", est).textContent = n;
            $("[data-estimasi-subtotal]", est).textContent = rupiah(total);
            $("[data-estimasi-total]", est).textContent = rupiah(total + adm);
        };
        const form = est.closest("form") || document;
        form.addEventListener("input", (e) => {
            // Jumlah sampel tidak mengisi jumlah pengujian: tiap parameter diisi sendiri (bawaan 1).
            upd();
        });
        form.addEventListener("change", (e) => {
            if (e.target.matches("input[data-param]")) upd();
        });
        // Indeks baru selalu lebih besar dari yang ada, supaya nama field tidak bentrok setelah ada yang dihapus.
        const gerakBerkurang = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        let berikut =
            Number(daftar?.dataset.berikut) ||
            (daftar ? $$("[data-produk]", daftar).length : 0);
        tombolTambah?.addEventListener("click", () => {
            if (!daftar || !tpl || $$("[data-produk]", daftar).length >= maks)
                return;
            const i = berikut++;
            const wrap = document.createElement("div");
            wrap.innerHTML = tpl.innerHTML.replaceAll("__i__", String(i));
            const blok = wrap.firstElementChild;
            if (!gerakBerkurang) blok.classList.add("is-entering");
            daftar.appendChild(blok);
            upd();
            if (!gerakBerkurang) {
                requestAnimationFrame(() => {
                    blok.classList.remove("is-entering");
                });
            }
            blok.scrollIntoView({ behavior: gerakBerkurang ? "auto" : "smooth", block: "nearest" });
            $('input[name$="[nama]"]', blok)?.focus();
        });
        daftar?.addEventListener("click", (e) => {
            const hapus = e.target.closest("[data-produk-hapus]");
            if (!hapus || $$("[data-produk]", daftar).length < 2) return;
            const blok = hapus.closest("[data-produk]");
            if (!blok || blok.classList.contains("is-leaving")) return;
            if (gerakBerkurang) {
                blok.remove();
                upd();
                return;
            }
            blok.classList.add("is-leaving");
            setTimeout(() => {
                blok.remove();
                upd();
            }, 220);
        });
        upd();
    }

    // Cloud drag-and-drop uploader with client-side validation, progress bar, and X remove button
    $$("[data-file-upload]").forEach((box) => {
        const input = $('input[type="file"]', box);
        const dropzone = $("[data-dropzone]", box);
        const summaryEl = $("[data-file-summary]", box);
        const countEl = $("[data-file-count]", box);
        const totalEl = $("[data-file-total]", box);
        const listEl = $("[data-file-list]", box);
        const errBox = $("[data-file-error]", box);
        const errText = $("[data-file-error-text]", box);
        if (!input || !listEl) return;

        const maxFiles = Number(input.dataset.maxFiles || 3);
        const maxSize = Number(input.dataset.maxSize || 5242880);
        const allowedExt = (input.dataset.allowedExt || "pdf,jpg,jpeg,png")
            .split(",")
            .map((s) => s.trim().toLowerCase())
            .filter(Boolean);
        const allowedLabel = allowedExt.length === 1
            ? allowedExt[0].toUpperCase()
            : "PDF, JPG, atau PNG";
        let berkasAktif = [];

        const formatBytes = (bytes) => {
            if (bytes >= 1048576) return (bytes / 1048576).toFixed(2).replace(/\.00$/, "") + " MB";
            return Math.max(1, Math.round(bytes / 1024)) + " KB";
        };

        const setError = (msg) => {
            if (!errBox) return;
            if (errText) errText.textContent = msg;
            else errBox.textContent = msg;
            errBox.style.display = msg ? "flex" : "none";
            errBox.classList.toggle("hidden", !msg);
        };

        const syncFilesToInput = (fileArray) => {
            berkasAktif = fileArray;
            const dt = new DataTransfer();
            berkasAktif.forEach((f) => dt.items.add(f));
            input.files = dt.files;
        };

        const renderFiles = () => {
            const files = berkasAktif;
            const totalSize = files.reduce((acc, f) => acc + f.size, 0);

            listEl.innerHTML = "";
            listEl.classList.toggle("hidden", files.length === 0);
            if (summaryEl) {
                summaryEl.style.display = files.length > 0 ? "flex" : "none";
                summaryEl.classList.toggle("hidden", files.length === 0);
            }
            if (countEl) countEl.textContent = files.length + " / " + maxFiles + " berkas";
            if (totalEl) totalEl.textContent = formatBytes(totalSize) + " (maks. 5 MB/berkas)";

            files.forEach((f, idx) => {
                const ext = (f.name.split(".").pop() || "FILE").toUpperCase();

                const li = document.createElement("li");
                li.className = "flex items-center justify-between gap-3 rounded-xl border border-kabut-200 bg-kabut-50/40 px-3.5 py-2.5 text-xs";

                const left = document.createElement("div");
                left.className = "flex min-w-0 flex-1 items-center gap-3";

                // Uniform extension badge for all file types
                const badge = document.createElement("span");
                badge.className = "flex h-9 w-11 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-white text-[10px] font-extrabold tracking-wider " + (ext === "PDF" ? "text-karang-600" : "text-laut-700");
                badge.textContent = ext;

                const info = document.createElement("div");
                info.className = "min-w-0 flex-1";
                const nama = document.createElement("p");
                nama.className = "truncate text-sm font-semibold text-tinta";
                nama.textContent = f.name;
                const meta = document.createElement("p");
                meta.className = "num mt-0.5 text-xs text-kabut-600";
                meta.textContent = formatBytes(f.size);
                info.append(nama, meta);

                left.append(badge, info);

                // Clean X icon button to cancel/remove individual file
                const btn = document.createElement("button");
                btn.type = "button";
                btn.className = "inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-kabut-600 transition-colors duration-150 hover:bg-karang-50 hover:text-karang-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-laut-600";
                btn.setAttribute("aria-label", "Batalkan berkas " + f.name);
                btn.title = "Hapus berkas";
                btn.innerHTML = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
                btn.addEventListener("click", () => {
                    const sisa = berkasAktif.filter((_, j) => j !== idx);
                    syncFilesToInput(sisa);
                    setError("");
                    renderFiles();
                });

                li.append(left, btn);
                listEl.appendChild(li);
            });
        };

        const prosesBerkas = (incomingFiles) => {
            const incoming = Array.from(incomingFiles || []);
            if (incoming.length === 0) return;

            setError("");
            const errors = [];
            const validBaru = [];

            for (const f of incoming) {
                const ext = (f.name.split(".").pop() || "").toLowerCase();
                if (!allowedExt.includes(ext)) {
                    errors.push('Format "' + f.name + '" ditolak (hanya ' + allowedLabel + ').');
                    continue;
                }
                if (f.size > maxSize) {
                    errors.push('Berkas "' + f.name + '" (' + formatBytes(f.size) + ") tidak dapat diunggah karena melebihi batas ukuran 5 MB per file.");
                    continue;
                }
                validBaru.push(f);
            }

            if (maxFiles === 1) {
                if (incoming.length > 1) {
                    errors.push("Maksimal 1 berkas yang dapat diunggah.");
                }
                if (validBaru.length > 0) {
                    syncFilesToInput([validBaru[0]]);
                }
            } else {
                const gabungan = [...berkasAktif, ...validBaru];
                if (gabungan.length > maxFiles) {
                    errors.push("Maksimal " + maxFiles + " berkas yang dapat diunggah.");
                    syncFilesToInput(gabungan.slice(0, maxFiles));
                } else {
                    syncFilesToInput(gabungan);
                }
            }

            renderFiles();
            if (errors.length > 0) setError(errors[0]);
        };

        input.addEventListener("change", () => {
            const dipilih = Array.from(input.files || []);
            prosesBerkas(dipilih);
        });

        // Drag-and-drop interactions on cloud dropzone
        if (dropzone) {
            ["dragenter", "dragover"].forEach((ev) => {
                dropzone.addEventListener(ev, (e) => {
                    e.preventDefault();
                    dropzone.classList.add("border-laut-600", "bg-laut-100/60");
                });
            });
            ["dragleave", "drop"].forEach((ev) => {
                dropzone.addEventListener(ev, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove("border-laut-600", "bg-laut-100/60");
                });
            });
            dropzone.addEventListener("drop", (e) => {
                if (e.dataTransfer?.files?.length) prosesBerkas(e.dataTransfer.files);
            });
        }
    });

    // Dismissible top flash/error alerts via close button or Escape key
    document.addEventListener("click", (e) => {
        const closeBtn = e.target.closest("[data-alert-close]");
        if (closeBtn) closeBtn.closest("[data-dismissible-alert]")?.remove();
    });
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
            $$("[data-dismissible-alert]").forEach((el) => el.remove());
        }
    });

    // Client-side validation for permohonan submission form before submit guard locks buttons
    const validasiPermohonan = (form) => {
        if (!form.hasAttribute("data-permohonan-validate")) return true;

        const gerakBerkurang = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        let pertamaBermasalah = null;

        const tandaiError = (container, inputEl, pesan) => {
            if (!container) return;
            if (inputEl) {
                inputEl.classList.add("is-invalid");
                inputEl.setAttribute("aria-invalid", "true");
            }
            let err = $("[data-client-error]", container);
            if (!err) {
                err = document.createElement("p");
                err.className = "error";
                err.setAttribute("data-client-error", "");
                container.appendChild(err);
            }
            err.textContent = pesan;
            if (!pertamaBermasalah) pertamaBermasalah = inputEl || container;
        };

        const bersihkanError = (container, inputEl) => {
            if (!container) return;
            if (inputEl) {
                inputEl.classList.remove("is-invalid");
                inputEl.removeAttribute("aria-invalid");
            }
            $("[data-client-error]", container)?.remove();
        };

        // Validate required text and number inputs
        $$("input[required]:not([type='checkbox']):not([type='radio'])", form).forEach((inp) => {
            const box = inp.parentElement;
            const val = inp.value.trim();
            if (!val) {
                tandaiError(box, inp, "Kolom ini wajib diisi.");
                return;
            }
            if (inp.type === "number") {
                const n = Number(val);
                const min = inp.min !== "" ? Number(inp.min) : -Infinity;
                const max = inp.max !== "" ? Number(inp.max) : Infinity;
                if (Number.isNaN(n) || n < min || n > max) {
                    tandaiError(box, inp, "Nilai harus antara " + min + " sampai " + max + ".");
                    return;
                }
            }
            bersihkanError(box, inp);
        });

        // Validate at least one parameter selected per product block
        $$("[data-produk]", form).forEach((blok) => {
            const group = $("[data-param-group]", blok);
            const adaTerpilih = Boolean($("input[data-param]:checked", blok));
            if (!adaTerpilih) {
                const detailsPertama = $("details", group);
                if (detailsPertama) detailsPertama.open = true;
                const cbPertama = $("input[data-param]", group);
                tandaiError(group, cbPertama, "Pilih minimal satu parameter uji untuk produk ini.");
            } else {
                bersihkanError(group, null);
            }
        });

        // Validate all consent checkboxes when present
        const setujuGroup = $("[data-setuju-group]", form);
        if (setujuGroup) {
            const setujuBox = $("[data-setuju-box]", setujuGroup);
            const semua = $$('input[type="checkbox"]', setujuGroup);
            const belumSemua = semua.some((cb) => !cb.checked);
            if (belumSemua) {
                setujuBox?.classList.add("!border-karang-500");
                const targetCb = semua.find((cb) => !cb.checked) || semua[0];
                tandaiError(setujuGroup, targetCb, "Centang seluruh persetujuan permohonan.");
            } else {
                setujuBox?.classList.remove("!border-karang-500");
                bersihkanError(setujuGroup, null);
            }
        }

        if (pertamaBermasalah) {
            pertamaBermasalah.scrollIntoView({ behavior: gerakBerkurang ? "auto" : "smooth", block: "center" });
            pertamaBermasalah.focus({ preventScroll: true });
            return false;
        }
        return true;
    };

    // Konfirmasi tindakan penting + cegah kirim ganda
    let dirty = false;
    $$("form[data-guard]").forEach((form) => {
        form.addEventListener("input", (e) => {
            dirty = true;
            const t = e.target;
            if (t instanceof HTMLInputElement && t.type !== "checkbox" && t.type !== "radio") {
                t.classList.remove("is-invalid");
                t.removeAttribute("aria-invalid");
                $("[data-client-error]", t.parentElement)?.remove();
            }
        });
        form.addEventListener("change", (e) => {
            const t = e.target;
            if (t instanceof HTMLInputElement && t.matches("input[data-param]")) {
                const blok = t.closest("[data-produk]");
                const group = $("[data-param-group]", blok);
                if (blok && $("input[data-param]:checked", blok)) {
                    $("[data-client-error]", group)?.remove();
                }
            }
            if (t instanceof HTMLInputElement && t.closest("[data-setuju-group]")) {
                const group = t.closest("[data-setuju-group]");
                const semua = $$('input[type="checkbox"]', group);
                if (semua.every((cb) => cb.checked)) {
                    $("[data-setuju-box]", group)?.classList.remove("!border-karang-500");
                    $("[data-client-error]", group)?.remove();
                }
            }
        });
        form.addEventListener("submit", (e) => {
            if (!validasiPermohonan(form)) {
                e.preventDefault();
                return;
            }
            const fileReq = $$("[data-file-upload] input[data-file-required]", form).find((inp) => !inp.files || inp.files.length === 0);
            if (fileReq) {
                e.preventDefault();
                const box = fileReq.closest("[data-file-upload]");
                const errBox = $("[data-file-error]", box);
                const errText = $("[data-file-error-text]", box);
                const msg = "Pilih berkas terlebih dahulu.";
                if (errBox) {
                    if (errText) errText.textContent = msg;
                    else errBox.textContent = msg;
                    errBox.style.display = "flex";
                    errBox.classList.remove("hidden");
                }
                const dz = $("[data-dropzone]", box);
                dz?.scrollIntoView({ behavior: "smooth", block: "center" });
                dz?.focus({ preventScroll: true });
                return;
            }
            const btn = e.submitter;
            if (btn?.dataset.confirm && !window.confirm(btn.dataset.confirm)) {
                e.preventDefault();
                return;
            }
            dirty = false;
            // Tombol yang dinonaktifkan tidak ikut terkirim: salin nama/nilainya ke input tersembunyi.
            if (btn?.name) {
                const h = document.createElement("input");
                h.type = "hidden";
                h.name = btn.name;
                h.value = btn.value;
                form.appendChild(h);
            }
            $$("button", form).forEach((b) => {
                b.disabled = true;
            });
            if (btn) btn.setAttribute("aria-busy", "true");
        });
    });
    $$("button[data-confirm]").forEach((btn) => {
        const form = btn.form;
        if (!form || form.hasAttribute("data-guard")) return;
        form.addEventListener("submit", (e) => {
            if (e.submitter === btn && !window.confirm(btn.dataset.confirm))
                e.preventDefault();
        });
    });

    // Jalur uji di layar sempit bisa digeser: langsung tampilkan langkah yang sedang berjalan.
    $$(".jalur").forEach((j) => {
        const now = $('[aria-current="step"]', j);
        const box = j.closest(".overflow-x-auto");
        if (now && box && box.scrollWidth > box.clientWidth) {
            box.scrollLeft = Math.max(
                0,
                now.offsetLeft - box.clientWidth / 2 + now.offsetWidth / 2,
            );
        }
    });

    // Cetak LHU
    $("[data-print]")?.addEventListener("click", () => window.print());

    // Pembaruan real-time: cek sidik versi data berkala; muat ulang bila berubah.
    // Tidak memuat ulang paksa saat pengguna sedang mengisi form.
    const body = document.body;
    const url = body.dataset.pollUrl;
    if (url) {
        const id = body.dataset.pollId;
        const every = Math.max(5, Number(body.dataset.pollSeconds || 8)) * 1000;
        const bar = $("[data-refresh-bar]");
        let base = null;
        let timer = null;
        body.addEventListener("versi-data", (e) => {
            base = e.detail;
        });
        const check = async () => {
            if (document.hidden) return;
            try {
                const res = await fetch(
                    url + (id ? "?p=" + encodeURIComponent(id) : ""),
                    {
                        headers: { Accept: "application/json" },
                        credentials: "same-origin",
                    },
                );
                if (res.status === 401 || res.redirected) {
                    clearInterval(timer);
                    return;
                }
                if (!res.ok) return;
                const { v } = await res.json();
                if (base === null) {
                    base = v;
                    return;
                }
                if (v !== base) {
                    const typing =
                        dirty ||
                        (document.activeElement &&
                            /INPUT|TEXTAREA|SELECT/.test(
                                document.activeElement.tagName,
                            ) &&
                            document.activeElement.closest("form"));
                    if (typing) bar?.classList.remove("hidden");
                    else window.location.reload();
                }
            } catch (_) {
                /* jaringan putus sementara: coba lagi di putaran berikutnya */
            }
        };
        check();
        timer = setInterval(check, every);
        document.addEventListener("visibilitychange", () => {
            if (!document.hidden) check();
        });
    }
    $("[data-refresh-now]")?.addEventListener("click", () =>
        window.location.reload(),
    );

    // Panduan: tampilkan satu bagian per halaman dengan tombol ← → (gaya buku panduan).
    // Tanpa JavaScript semua bagian tetap tampil berurutan; saat dicetak/disimpan PDF semua bagian ikut.
    const panduan = $("[data-panduan]");
    if (panduan) {
        const bab = $$("[data-bab]", panduan);
        const daftar = $$("[data-bab-link]");
        const n = bab.length;
        let aktif = 0;
        const tampilBab = (k, gulir) => {
            aktif = Math.max(0, Math.min(n - 1, k));
            bab.forEach((b, j) => b.classList.toggle("hidden", j !== aktif));
            daftar.forEach((a, j) => {
                if (j === aktif) a.setAttribute("aria-current", "true");
                else a.removeAttribute("aria-current");
            });
            $$("[data-bab-pos]").forEach((e) => {
                e.textContent = aktif + 1 + " / " + n;
            });
            $$("[data-bab-judul]").forEach((e) => {
                e.textContent = bab[aktif].dataset.judul;
            });
            $$("[data-bab-prev]").forEach((b) => {
                b.disabled = aktif === 0;
            });
            $$("[data-bab-next]").forEach((b) => {
                b.disabled = aktif === n - 1;
            });
            if (history.replaceState)
                history.replaceState(null, "", "#" + bab[aktif].id);
            if (gulir)
                panduan.scrollIntoView({ block: "start", behavior: "smooth" });
        };
        const dariHash = () =>
            Math.max(
                0,
                bab.findIndex((b) => "#" + b.id === window.location.hash),
            );
        const bar = $("[data-bab-bar]", panduan);
        bar?.classList.replace("hidden", "flex");
        daftar.forEach((a, j) =>
            a.addEventListener("click", (e) => {
                e.preventDefault();
                tampilBab(j, true);
            }),
        );
        $$("[data-bab-ke]", panduan).forEach((a) =>
            a.addEventListener("click", (e) => {
                e.preventDefault();
                tampilBab(Number(a.dataset.babKe), true);
            }),
        );
        $$("[data-bab-prev]").forEach((b) =>
            b.addEventListener("click", () => tampilBab(aktif - 1, false)),
        );
        $$("[data-bab-next]").forEach((b) =>
            b.addEventListener("click", () => tampilBab(aktif + 1, false)),
        );
        document.addEventListener("keydown", (e) => {
            if (
                e.target.closest(
                    "input, textarea, select, [contenteditable]",
                ) ||
                e.altKey ||
                e.ctrlKey ||
                e.metaKey
            )
                return;
            if (e.key === "ArrowRight") tampilBab(aktif + 1, false);
            if (e.key === "ArrowLeft") tampilBab(aktif - 1, false);
        });
        window.addEventListener("hashchange", () =>
            tampilBab(dariHash(), false),
        );
        tampilBab(dariHash(), false);
    }

    // Kotak yang bisa ditutup (mis. ajakan membaca panduan); diingat di browser ini saja.
    $$("[data-dismissable]").forEach((box) => {
        const key = "sipelab.tutup." + box.dataset.dismissable;
        try {
            if (localStorage.getItem(key)) {
                box.remove();
                return;
            }
        } catch (_) {
            /* penyimpanan diblokir */
        }
        $("[data-dismiss]", box)?.addEventListener("click", () => {
            try {
                localStorage.setItem(key, "1");
            } catch (_) {
                /* abaikan */
            }
            box.remove();
        });
    });

    // Lencana chat belum dibaca + penanda online (permintaan ini juga memperbarui "terakhir aktif").
    const statusUrl = body.dataset.chatStatusUrl;
    if (statusUrl) {
        let belumAwal = null;
        const cekStatus = async () => {
            if (document.hidden) return;
            try {
                const res = await fetch(statusUrl, {
                    headers: { Accept: "application/json" },
                    credentials: "same-origin",
                });
                if (!res.ok || res.redirected) return;
                const { belum } = await res.json();
                $$("[data-chat-badge]").forEach((b) => {
                    b.textContent = belum;
                    b.classList.toggle("hidden", !belum);
                });
                // Di kotak masuk petugas: ada pesan baru di percakapan lain => tawarkan muat ulang daftar.
                if (
                    belumAwal !== null &&
                    belum > belumAwal &&
                    $("[data-chat-inbox]")
                ) {
                    $("[data-refresh-bar]")?.classList.remove("hidden");
                }
                belumAwal = belum;
            } catch (_) {
                /* coba lagi nanti */
            }
        };
        cekStatus();
        setInterval(cekStatus, 15000);
    }

  // Paraf penyelia: digambar di kanvas (mouse/jari/pena), disimpan sebagai PNG ke input tersembunyi.
  $$('[data-paraf]').forEach((box) => {
    const kanvas = $('canvas', box);
    const input = $('input[type="hidden"]', box);
    const ctx = kanvas.getContext('2d');
    let gambar = false;
    let ada = false;
    const titik = (e) => {
      const r = kanvas.getBoundingClientRect();
      return [(e.clientX - r.left) * (kanvas.width / r.width), (e.clientY - r.top) * (kanvas.height / r.height)];
    };
    const kosongkan = () => {
      ctx.clearRect(0, 0, kanvas.width, kanvas.height);
      input.value = '';
      ada = false;
    };
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = '#0b2a6b';
    // Form kembali karena ada isian lain yang salah: tampilkan lagi coretan yang sudah dibuat.
    if (input.value.startsWith('data:image/png;base64,')) {
      const lama = new Image();
      lama.onload = () => ctx.drawImage(lama, (kanvas.width - lama.width) / 2, (kanvas.height - lama.height) / 2);
      lama.src = input.value;
    }
    kanvas.addEventListener('pointerdown', (e) => {
      e.preventDefault();
      kanvas.setPointerCapture(e.pointerId);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      gambar = true;
      const [x, y] = titik(e);
      ctx.beginPath();
      ctx.moveTo(x, y);
      ctx.lineTo(x + 0.1, y + 0.1);
      ctx.stroke();
    });
    kanvas.addEventListener('pointermove', (e) => {
      if (!gambar) return;
      const [x, y] = titik(e);
      ctx.lineTo(x, y);
      ctx.stroke();
      ada = true;
    });
    const selesai = () => {
      if (!gambar) return;
      gambar = false;
      if (ada) input.value = potong();
      input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    // Simpan hanya area coretan supaya tanda tangan/paraf pas di tengah saat dicetak, tanpa ruang kosong kanvas.
    const potong = () => {
      const { width: w, height: h } = kanvas;
      const px = ctx.getImageData(0, 0, w, h).data;
      let x0 = w, y0 = h, x1 = -1, y1 = -1;
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          if (px[(y * w + x) * 4 + 3] > 0) {
            if (x < x0) x0 = x;
            if (x > x1) x1 = x;
            if (y < y0) y0 = y;
            if (y > y1) y1 = y;
          }
        }
      }
      if (x1 < 0) return kanvas.toDataURL('image/png');
      const pad = 4;
      x0 = Math.max(0, x0 - pad); y0 = Math.max(0, y0 - pad);
      x1 = Math.min(w - 1, x1 + pad); y1 = Math.min(h - 1, y1 + pad);
      const hasil = document.createElement('canvas');
      hasil.width = x1 - x0 + 1;
      hasil.height = y1 - y0 + 1;
      hasil.getContext('2d').drawImage(kanvas, x0, y0, hasil.width, hasil.height, 0, 0, hasil.width, hasil.height);
      return hasil.toDataURL('image/png');
    };
    kanvas.addEventListener('pointerup', selesai);
    kanvas.addEventListener('pointercancel', selesai);
    $('[data-paraf-hapus]', box)?.addEventListener('click', () => {
      kosongkan();
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  $$('form[data-autosimpan]').forEach((form) => {
    const status = $('[data-autosimpan-status]', form);
    let jeda = null;
    let berjalan = false;
    let ulang = false;
    let dikirim = false;
    let gagal = false;
    const diubah = new Set();
    const idParam = (nama) => /^(?:hasil|lk)\[(\d+)\]/.exec(nama || '')?.[1];
    const simpan = async () => {
      clearTimeout(jeda);
      if (dikirim) return;
      if (berjalan) {
        ulang = true;
        return;
      }
      berjalan = true;
      status.textContent = 'Menyimpan...';
      let ok = false;
      let pesan = '';
      const kirim = new Set(diubah);
      diubah.clear();
      const isi = new FormData(form);
      // Hanya parameter yang diubah, supaya isian analis lain tidak tertimpa.
      [...new Set(isi.keys())].forEach((k) => {
        const id = idParam(k);
        if (id && !kirim.has(id)) isi.delete(k);
      });
      try {
        const res = await fetch(form.dataset.autosimpan, { method: 'POST', body: isi, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        ok = res.ok && !res.redirected;
        const data = await res.json().catch(() => ({}));
        if (ok && data.v) body.dispatchEvent(new CustomEvent('versi-data', { detail: data.v }));
        if (!ok && [409, 422].includes(res.status)) pesan = data.message || '';
        else if (!ok && res.status < 500 && res.status !== 429) pesan = 'Muat ulang halaman ini.';
      } catch (_) {
        ok = false;
      }
      berjalan = false;
      gagal = !ok;
      if (gagal) kirim.forEach((id) => diubah.add(id));
      if (ulang) {
        ulang = false;
        simpan();
        return;
      }
      status.textContent = ok ? 'Tersimpan.' : `Belum tersimpan. ${pesan || 'Periksa koneksi.'}`;
      if (gagal && !pesan) jeda = setTimeout(simpan, 5000);
    };
    const tandai = (e) => {
      const id = idParam(e.target.name);
      if (id) diubah.add(id);
    };
    form.addEventListener('input', (e) => {
      tandai(e);
      clearTimeout(jeda);
      jeda = setTimeout(simpan, 700);
    });
    form.addEventListener('change', (e) => {
      tandai(e);
      simpan();
    });
    form.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      dikirim = true;
      clearTimeout(jeda);
    });
  });

  // Pilih panelis: tampilkan jumlah terpilih, dan kunci sisanya bila sudah cukup.
  $$('[data-panelis]').forEach((box) => {
    const maks = Number(box.dataset.panelis);
    const semua = $$('input[type=checkbox]', box);
    const sync = () => {
      const n = semua.filter((c) => c.checked).length;
      $('[data-panelis-jumlah]', box).textContent = `${n} dari ${maks} dipilih`;
      semua.forEach((c) => { c.disabled = !c.checked && n >= maks; });
    };
    semua.forEach((c) => c.addEventListener('change', sync));
    sync();
  });

  // Nilai organoleptik: rata-rata tiap kolom dan hasil yang akan dicetak di LHP (server menghitung ulang saat disimpan).
  $$('[data-organo]').forEach((box) => {
    const hitung = () => {
      const teks = [];
      $$('[data-rata]', box).forEach((sel) => {
        const nilai = $$('input[data-kolom]', box).filter((i) => i.dataset.kolom === sel.dataset.rata)
          .map((i) => parseFloat(i.value.replace(',', '.'))).filter((v) => !Number.isNaN(v));
        const rata = nilai.length ? String(Math.round((nilai.reduce((a, b) => a + b, 0) / nilai.length) * 10) / 10).replace('.', ',') : '';
        sel.textContent = rata;
        if (rata) teks.push(`${sel.dataset.rata} ${rata}`);
      });
      $('[data-organo-hasil]', box).textContent = teks.join('; ') || '–';
    };
    box.addEventListener('input', hitung);
    hitung();
  });

  // Pangkat hasil uji (mis. 2,5 x 10³): tombol x² menyalakan mode pangkat; angka & tanda yang diketik menjadi superskrip.
  const SUP = { 0: '⁰', 1: '¹', 2: '²', 3: '³', 4: '⁴', 5: '⁵', 6: '⁶', 7: '⁷', 8: '⁸', 9: '⁹', '-': '⁻', '+': '⁺' };
  $$('[data-pangkat]').forEach((btn) => {
    const input = document.getElementById(btn.dataset.pangkat);
    if (!input) return;
    const atur = (aktif) => {
      btn.setAttribute('aria-pressed', aktif ? 'true' : 'false');
      btn.classList.toggle('bg-laut-600', aktif);
      btn.classList.toggle('text-white', aktif);
    };
    btn.addEventListener('click', () => {
      atur(btn.getAttribute('aria-pressed') !== 'true');
      input.focus();
    });
    input.addEventListener('beforeinput', (e) => {
      if (btn.getAttribute('aria-pressed') !== 'true' || e.inputType !== 'insertText' || !e.data) return;
      const ubah = [...e.data].map((c) => SUP[c] ?? c).join('');
      if (ubah === e.data) return;
      e.preventDefault();
      input.setRangeText(ubah, input.selectionStart, input.selectionEnd, 'end');
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    // Keluar dari kolom mengakhiri mode pangkat.
    input.addEventListener('blur', (e) => { if (e.relatedTarget !== btn) atur(false); });
  });

  // Tinggi batang grafik beranda (persen). Lewat JavaScript karena CSP melarang atribut style di HTML.
  $$('[data-tinggi]').forEach((el) => { el.style.height = `${el.dataset.tinggi}%`; });

  // Daftar pilihan yang bisa digulir: dipakai semua select.input dan input yang punya datalist (pilih atau ketik).
  // Tinggi daftar dibatasi di CSS (.pilihan-daftar). Tanpa JavaScript, dropdown bawaan browser tetap dipakai.
  const daftar = document.createElement('ul');
  daftar.className = 'pilihan-daftar';
  daftar.id = 'pilihan-daftar';
  daftar.setAttribute('role', 'listbox');
  daftar.hidden = true;
  document.body.append(daftar);
  let pemilik = null;
  let sorot = -1;

  const ambilKolom = (t) => {
    const el = t instanceof Element ? t.closest('input[list], input[data-pilihan], select.input') : null;
    if (!el || el.disabled || el.readOnly || el.multiple) return null;
    if (el.hasAttribute('list')) {
      el.dataset.pilihan = el.getAttribute('list');
      el.removeAttribute('list');
      el.setAttribute('autocomplete', 'off');
    }
    return el;
  };
  const opsiKolom = (el) => el.tagName === 'SELECT'
    ? Array.from(el.options).filter((o) => !o.disabled && !o.hidden).map((o) => ({ nilai: o.value, teks: o.textContent.trim() }))
    : Array.from(document.getElementById(el.dataset.pilihan)?.options ?? []).map((o) => ({ nilai: o.value, teks: o.value }));
  const tutupDaftar = () => {
    if (!pemilik) return;
    pemilik.setAttribute('aria-expanded', 'false');
    pemilik.removeAttribute('aria-activedescendant');
    pemilik = null;
    daftar.hidden = true;
  };
  const letakkan = () => {
    if (!pemilik) return;
    const r = pemilik.getBoundingClientRect();
    if (!pemilik.isConnected || r.bottom < 0 || r.top > window.innerHeight) return tutupDaftar();
    daftar.style.minWidth = `${r.width}px`;
    daftar.style.left = `${Math.max(8, Math.min(r.left, window.innerWidth - daftar.offsetWidth - 8))}px`;
    const keAtas = window.innerHeight - r.bottom < daftar.offsetHeight + 12 && r.top > daftar.offsetHeight + 12;
    daftar.style.top = `${keAtas ? r.top - daftar.offsetHeight - 6 : r.bottom + 6}px`;
  };
  const sorotKe = (i) => {
    const li = Array.from(daftar.children);
    sorot = li.length ? (i + li.length) % li.length : -1;
    li.forEach((x, n) => x.classList.toggle('is-sorot', n === sorot));
    const aktif = li[sorot];
    if (!aktif) return pemilik?.removeAttribute('aria-activedescendant');
    pemilik?.setAttribute('aria-activedescendant', aktif.id);
    if (aktif.offsetTop < daftar.scrollTop) daftar.scrollTop = aktif.offsetTop - 4;
    else if (aktif.offsetTop + aktif.offsetHeight > daftar.scrollTop + daftar.clientHeight) daftar.scrollTop = aktif.offsetTop + aktif.offsetHeight - daftar.clientHeight + 4;
  };
  const bukaDaftar = (el, saring = false) => {
    const cari = saring ? el.value.trim().toLowerCase() : '';
    const opsi = opsiKolom(el).filter((o) => o.teks.toLowerCase().includes(cari));
    if (pemilik !== el) tutupDaftar();
    if (!opsi.length) return tutupDaftar();
    daftar.replaceChildren(...opsi.map((o, n) => {
      const li = document.createElement('li');
      li.id = `pilihan-${n}`;
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', String(o.nilai === el.value));
      li.dataset.nilai = o.nilai;
      li.textContent = o.teks;
      return li;
    }));
    pemilik = el;
    daftar.hidden = false;
    daftar.scrollTop = 0;
    el.setAttribute('role', 'combobox');
    el.setAttribute('aria-controls', daftar.id);
    el.setAttribute('aria-expanded', 'true');
    letakkan();
    const terpilih = opsi.findIndex((o) => o.nilai === el.value);
    if (terpilih >= 0) sorotKe(terpilih);
    else {
      sorot = -1;
      daftar.scrollTop = 0;
      el.removeAttribute('aria-activedescendant');
      Array.from(daftar.children).forEach((x) => x.classList.remove('is-sorot'));
    }
  };
  const pilihNilai = (li) => {
    const el = pemilik;
    if (!el || !li) return;
    const berubah = el.value !== li.dataset.nilai;
    el.value = li.dataset.nilai;
    tutupDaftar();
    if (!berubah) return;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    tutupDaftar();
  };

  // Atribut list dilepas sebelum kolom dipakai supaya daftar bawaan browser tidak ikut muncul.
  document.addEventListener('focusin', (e) => ambilKolom(e.target));
  document.addEventListener('pointerdown', (e) => {
    if (pemilik && e.target !== pemilik && !daftar.contains(e.target)) tutupDaftar();
    ambilKolom(e.target);
  });
  document.addEventListener('mousedown', (e) => {
    if (daftar.contains(e.target)) return e.preventDefault();
    const el = ambilKolom(e.target);
    // Di layar sentuh, select memakai pemilih bawaan HP yang memang sudah bisa digulir.
    if (e.button !== 0 || el?.tagName !== 'SELECT' || window.matchMedia('(pointer: coarse)').matches) return;
    e.preventDefault();
    el.focus();
    if (pemilik === el) tutupDaftar();
    else bukaDaftar(el);
  });
  document.addEventListener('click', (e) => {
    const li = e.target instanceof Element ? e.target.closest('.pilihan-daftar > li') : null;
    if (li) return pilihNilai(li);
    const el = ambilKolom(e.target);
    if (el?.tagName === 'INPUT' && pemilik !== el) bukaDaftar(el);
  });
  document.addEventListener('input', (e) => {
    const el = ambilKolom(e.target);
    if (!el || !e.isTrusted) return;
    if (el.tagName === 'INPUT') bukaDaftar(el, true);
    else if (pemilik === el) bukaDaftar(el);
  });
  document.addEventListener('focusout', (e) => { if (e.target === pemilik) tutupDaftar(); });
  document.addEventListener('keydown', (e) => {
    const el = ambilKolom(e.target);
    if (!el) return;
    const terbuka = pemilik === el;
    const pilih = el.tagName === 'SELECT';
    if (!terbuka) {
      if (['ArrowDown', 'ArrowUp'].includes(e.key) || (pilih && ['Enter', ' ', 'F4'].includes(e.key))) {
        e.preventDefault();
        bukaDaftar(el);
      }
      return;
    }
    if (e.key === 'ArrowDown') { e.preventDefault(); sorotKe(sorot + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); sorotKe(sorot < 0 ? -1 : sorot - 1); }
    else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); tutupDaftar(); }
    else if (e.key === 'Enter' || (pilih && e.key === ' ')) {
      if (sorot >= 0) { e.preventDefault(); pilihNilai(daftar.children[sorot]); }
      else tutupDaftar();
    }
  }, true);
  window.addEventListener('scroll', (e) => { if (e.target !== daftar) letakkan(); }, true);
  window.addEventListener('resize', letakkan);
})();
