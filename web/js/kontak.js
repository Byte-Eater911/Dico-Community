(function () {
  "use strict";
  const form = document.getElementById("kontakForm");
  if (!form) return;

  const $ = (id) => document.getElementById(id);
  const $$ = (sel) => Array.from(document.querySelectorAll(sel));
  const isEmail = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);
  const isPhone = (v) => /^(\+62|0)[0-9]{8,15}$/.test(v.trim().replace(/\s/g, ''));

  function setError(input, msg) {
    const f = input.closest(".field");
    f.classList.toggle("has-error", !!msg);
    const p = f.querySelector(".field__error");
    if (p) p.textContent = msg || "";
    input.setAttribute("aria-invalid", msg ? "true" : "false");
  }

  // Toggle email/telepon fields
  const tipeKontak = $("ktTipeKontak");
  const fieldEmail = $("fieldEmail");
  const fieldTelepon = $("fieldTelepon");
  
  tipeKontak.addEventListener("change", () => {
    const val = tipeKontak.value;
    if (val === "email") {
      fieldEmail.style.display = "block";
      fieldTelepon.style.display = "none";
      $("ktEmail").required = true;
      $("ktTelepon").required = false;
      $("ktEmail").value = "";
      setError($("ktEmail"), "");
      setError($("ktTelepon"), "");
    } else if (val === "whatsapp") {
      fieldEmail.style.display = "none";
      fieldTelepon.style.display = "block";
      $("ktEmail").required = false;
      $("ktTelepon").required = true;
      $("ktTelepon").value = "";
      setError($("ktEmail"), "");
      setError($("ktTelepon"), "");
    } else {
      fieldEmail.style.display = "none";
      fieldTelepon.style.display = "none";
      $("ktEmail").required = false;
      $("ktTelepon").required = false;
    }
  });

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const nama = $("ktNama"), email = $("ktEmail"), telepon = $("ktTelepon"), subjek = $("ktSubjek"), pesan = $("ktPesan");
    const note = $("ktNote");
    const tipe = tipeKontak.value;
    let ok = true;
    
    // Validasi dasar
    if (nama.value.trim().length < 3) { setError(nama, "Nama minimal 3 karakter."); ok = false; } else setError(nama, "");
    if (pesan.value.trim().length < 10) { setError(pesan, "Pesan minimal 10 karakter."); ok = false; } else setError(pesan, "");
    if (!subjek.value) { setError(subjek, "Pilih keperluan."); ok = false; } else setError(subjek, "");
    if (!tipe) { setError(tipeKontak, "Pilih tipe kontak."); ok = false; } else setError(tipeKontak, "");
    
    // Validasi email atau telepon
    if (tipe === "email") {
      if (!isEmail(email.value.trim())) { 
        setError(email, "Format email belum benar."); 
        ok = false; 
      } else setError(email, "");
    } else if (tipe === "whatsapp") {
      if (!telepon.value.trim()) {
        setError(telepon, "Nomor WhatsApp wajib diisi."); 
        ok = false;
      } else if (!isPhone(telepon.value)) {
        setError(telepon, "Format nomor WhatsApp belum benar. Contoh: +628123456789 atau 08123456789");
        ok = false;
      } else setError(telepon, "");
    }
    
    if (!ok) {
      const first = form.querySelector(".has-error .field__control");
      if (first) first.focus();
      return;
    }

    const body = new FormData();
    body.append('nama', nama.value.trim());
    body.append('subjek', subjek.value);
    body.append('pesan', pesan.value.trim());
    body.append('tipe_kontak', tipe);
    
    if (tipe === "email") {
      body.append('email', email.value.trim());
      body.append('telepon', '');
    } else {
      body.append('email', '');
      body.append('telepon', telepon.value.trim());
    }

    try {
      const response = await fetch('api/kontak.php', { method: 'POST', body, credentials: 'include' });
      const result = await response.json();
      if (!result.success) throw new Error(result.message || 'Gagal mengirim pesan');
      note.textContent = result.message;
      note.hidden = false;
      form.reset();
      $$(".field").forEach(f => f.classList.remove("has-error"));
      // Reset toggle visibility
      fieldEmail.style.display = "none";
      fieldTelepon.style.display = "none";
    } catch (error) {
      note.textContent = error.message || 'Terjadi kesalahan saat mengirim pesan';
      note.classList.add('error');
      note.hidden = false;
    }
  });
})();
