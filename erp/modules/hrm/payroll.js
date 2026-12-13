/* ============================================================
   DICO ERP - HRM Payroll
   Dimuat saat rute #hrm/payroll dibuka (lihat bagian akhir hrm.js).
   API : HRM_API_BASE + 'manage_payroll.php'
   Gaya: payroll.css (semua kelas berawalan "hp-")
   ============================================================ */
var HrmPayroll = (function () {
  var API = (typeof HRM_API_BASE !== 'undefined' ? HRM_API_BASE : 'modules/hrm/api/') + 'manage_payroll.php';
  var STATUS = {
    draft: { label: 'Draft', cls: 'hp-badge-draft' },
    final: { label: 'Final', cls: 'hp-badge-final' },
    dibayar: { label: 'Dibayar', cls: 'hp-badge-paid' }
  };
  var ICONS = {
    plus: '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
    left: '<polyline points="15 18 9 12 15 6"/>',
    refresh: '<polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>',
    lock: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    unlock: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>',
    pay: '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
    trash: '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
    print: '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    x: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    alert: '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>'
  };
  var MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  /* ---------- util ---------- */
  function ic(name, size) {
    var s = size || 16;
    return '<svg width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function rp(n) {
    var v = Math.round((Number(n) || 0) * 100) / 100;
    var dec = v % 1 === 0 ? 0 : 2;
    return 'Rp ' + v.toLocaleString('id-ID', { minimumFractionDigits: dec, maximumFractionDigits: dec });
  }
  function fmtDate(v) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v || ''));
    if (!m) return '–';
    return +m[3] + ' ' + MONTHS[+m[2] - 1] + ' ' + m[1];
  }
  function todayISO() {
    var d = new Date();
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
  }
  function thisMonth() {
    return todayISO().slice(0, 7);
  }
  function badge(status) {
    var s = STATUS[status] || { label: status, cls: '' };
    return '<span class="hp-badge ' + s.cls + '">' + esc(s.label) + '</span>';
  }
  function notify(msg, type) {
    if (typeof toast === 'function') toast(msg, type || 'success');
  }

  /* ---------- API ---------- */
  function api(query, body) {
    var opts = { method: body ? 'POST' : 'GET', headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    return fetch(API + (query ? '?' + query : ''), opts).then(function (res) {
      return res.text().then(function (txt) {
        var json = null;
        try { json = txt ? JSON.parse(txt) : null; } catch (e) { /* bukan JSON */ }
        if (!json || typeof json.success !== 'boolean') {
          throw new Error('Respons server tidak valid (HTTP ' + res.status + '). Pastikan Apache/PHP aktif dan file manage_payroll.php ada.');
        }
        if (!json.success) {
          var err = new Error(json.message || 'Permintaan gagal.');
          err.errors = json.errors || {};
          err.status = res.status;
          throw err;
        }
        return json;
      });
    }, function () {
      throw new Error('Tidak dapat menghubungi server. Pastikan Apache berjalan.');
    });
  }

  /* ---------- modal ---------- */
  var modalEl = null;
  var escHandler = null;
  function closeModal() {
    if (modalEl) { modalEl.remove(); modalEl = null; }
    if (escHandler) { document.removeEventListener('keydown', escHandler); escHandler = null; }
  }
  function openModal(title, body, footer, wide) {
    closeModal();
    modalEl = document.createElement('div');
    modalEl.className = 'hp-modal-backdrop';
    modalEl.innerHTML = '<div class="hp-modal' + (wide ? ' hp-modal-wide' : '') + '" role="dialog" aria-modal="true" aria-labelledby="hp-modal-title">' +
      '<div class="hp-modal-head"><h2 id="hp-modal-title">' + esc(title) + '</h2>' +
      '<button type="button" class="hp-icon-btn" data-close aria-label="Tutup">' + ic('x', 18) + '</button></div>' +
      '<div class="hp-modal-body">' + body + '</div>' +
      '<div class="hp-modal-foot">' + footer + '</div></div>';
    document.body.appendChild(modalEl);
    modalEl.addEventListener('mousedown', function (e) { if (e.target === modalEl) closeModal(); });
    modalEl.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-close]')) closeModal(); });
    escHandler = function (e) { if (e.key === 'Escape') closeModal(); };
    document.addEventListener('keydown', escHandler);
    var first = modalEl.querySelector('input,select,textarea');
    var box = modalEl;
    if (first) setTimeout(function () { if (!box.contains(document.activeElement)) first.focus(); }, 30);
    return modalEl;
  }
  function setBusy(btn, busy, text) {
    if (!btn) return;
    if (busy) { btn.dataset.label = btn.innerHTML; btn.disabled = true; btn.textContent = text || 'Memproses…'; }
    else { btn.disabled = false; if (btn.dataset.label) btn.innerHTML = btn.dataset.label; }
  }
  function showFieldErrors(root, err) {
    root.querySelectorAll('.hp-field-error').forEach(function (n) { n.textContent = ''; });
    var general = root.querySelector('[data-slot="error"]');
    var shown = false;
    Object.keys(err.errors || {}).forEach(function (k) {
      var n = root.querySelector('[data-err="' + k + '"]');
      if (n) { n.textContent = err.errors[k]; shown = true; }
    });
    if (general) general.textContent = shown ? '' : err.message;
  }
  /** Dialog konfirmasi; onOk mengembalikan Promise. */
  function confirmBox(title, html, okLabel, danger, onOk) {
    var m = openModal(title, '<div class="hp-confirm">' + html + '</div><p class="hp-form-error" data-slot="error"></p>',
      '<button type="button" class="hp-btn" data-close>Batal</button>' +
      '<button type="button" class="hp-btn ' + (danger ? 'hp-btn-danger' : 'hp-btn-primary') + '" data-ok>' + esc(okLabel) + '</button>');
    var ok = m.querySelector('[data-ok]');
    ok.addEventListener('click', function () {
      setBusy(ok, true);
      onOk().then(closeModal, function (err) { setBusy(ok, false); showFieldErrors(m, err); });
    });
  }

  /* ---------- halaman ---------- */
  function mount(el) {
    closeModal();
    var S = { view: 'list', periods: [], detail: null, accounts: null, loading: true, error: null };

    function render() {
      if (S.view === 'detail' && S.detail) return renderDetail();
      renderList();
    }

    /* ===== Daftar periode ===== */
    function loadList() {
      S.view = 'list'; S.loading = true; S.error = null; render();
      api('action=periods').then(function (j) {
        S.periods = j.data || []; S.loading = false; render();
      }, function (e) { S.loading = false; S.error = e.message; render(); });
    }

    function renderList() {
      var body;
      if (S.loading) body = '<p class="hp-empty">Memuat periode payroll…</p>';
      else if (S.error) body = '<div class="hp-alert hp-alert-error">' + ic('alert') + '<span>' + esc(S.error) + '</span></div>';
      else if (!S.periods.length) body = '<div class="hp-empty"><strong>Belum ada periode payroll.</strong><br>Klik <em>Buat Periode</em> untuk menghitung gaji bulan ini.</div>';
      else {
        body = '<div class="hp-table-wrap"><table class="hp-table"><thead><tr>' +
          '<th>Periode</th><th>Status</th><th class="hp-num">Karyawan</th><th class="hp-num">Total Gaji Bersih</th><th>Tanggal Bayar</th><th></th>' +
          '</tr></thead><tbody>' + S.periods.map(function (p) {
            return '<tr class="hp-row-link" data-open="' + p.id + '">' +
              '<td><strong>' + esc(p.label) + '</strong>' + (p.catatan ? '<div class="hp-muted">' + esc(p.catatan) + '</div>' : '') + '</td>' +
              '<td>' + badge(p.status) + '</td>' +
              '<td class="hp-num">' + (p.jumlah_karyawan || 0) + '</td>' +
              '<td class="hp-num">' + rp(p.total_bersih) + '</td>' +
              '<td>' + (p.tgl_bayar ? fmtDate(p.tgl_bayar) : '<span class="hp-muted">–</span>') + '</td>' +
              '<td class="hp-actions"><button type="button" class="hp-btn hp-btn-sm" data-open="' + p.id + '">Buka</button></td></tr>';
          }).join('') + '</tbody></table></div>';
      }
      var last = S.periods[0];
      var stats = (!S.loading && !S.error && last) ?
        '<div class="hp-stats">' +
        stat('Periode terakhir', esc(last.label), badge(last.status)) +
        stat('Gaji bersih periode terakhir', rp(last.total_bersih), (last.jumlah_karyawan || 0) + ' karyawan') +
        stat('Menunggu pembayaran', String(S.periods.filter(function (p) { return p.status !== 'dibayar'; }).length), 'periode draft / final') +
        '</div>' : '';
      el.innerHTML =
        '<header class="hp-head"><div><h1 class="hp-title">Payroll</h1>' +
        '<p class="hp-sub">Hitung, kunci, dan bayarkan gaji karyawan per bulan</p></div>' +
        '<button type="button" class="hp-btn hp-btn-primary" data-act="create">' + ic('plus') + 'Buat Periode</button></header>' +
        stats + '<section class="hp-card">' + body + '</section>';
    }

    function stat(label, value, hint) {
      return '<div class="hp-stat"><span class="hp-stat-label">' + esc(label) + '</span>' +
        '<span class="hp-stat-value">' + value + '</span><span class="hp-stat-hint">' + hint + '</span></div>';
    }

    function openCreate() {
      var m = openModal('Buat Periode Payroll',
        '<label class="hp-field"><span>Bulan</span><input type="month" name="periode" value="' + thisMonth() + '" required></label>' +
        '<p class="hp-field-error" data-err="periode"></p>' +
        '<label class="hp-field"><span>Catatan (opsional)</span><input type="text" name="catatan" maxlength="255" placeholder="Contoh: Gaji Desember + THR"></label>' +
        '<p class="hp-field-error" data-err="catatan"></p>' +
        '<p class="hp-help">Semua karyawan berstatus <strong>Aktif</strong> atau <strong>Cuti</strong> dimasukkan dengan gaji pokok dari Data Karyawan. ' +
        'Lembur, terlambat, dan tidak masuk dihitung otomatis dari menu <strong>Absensi</strong>; cuti <strong>Izin</strong> yang disetujui dipotong seperti tidak masuk. ' +
        'Selama masih draft, perhitungan selalu mengikuti data terbaru.</p>' +
        '<p class="hp-form-error" data-slot="error"></p>',
        '<button type="button" class="hp-btn" data-close>Batal</button><button type="button" class="hp-btn hp-btn-primary" data-ok>Buat &amp; Hitung</button>');
      var ok = m.querySelector('[data-ok]');
      ok.addEventListener('click', function () {
        setBusy(ok, true);
        api('', { action: 'create', periode: m.querySelector('[name=periode]').value, catatan: m.querySelector('[name=catatan]').value })
          .then(function (j) {
            closeModal(); notify(j.message);
            openDetail(j.data.id);
          }, function (err) { setBusy(ok, false); showFieldErrors(m, err); });
      });
    }

    /* ===== Detail periode ===== */
    function openDetail(id) {
      S.view = 'detail'; S.loading = true; S.error = null;
      if (!S.detail || S.detail.period.id !== id) S.detail = null;
      el.innerHTML = '<p class="hp-empty">Memuat rincian payroll…</p>';
      return api('action=detail&id=' + encodeURIComponent(id)).then(function (j) {
        S.detail = j.data; S.detail.warnings = j.data.warnings || []; S.loading = false; render();
      }, function (e) {
        S.view = 'list'; S.error = e.message; S.loading = false; render();
        notify(e.message, 'error');
      });
    }

    function renderDetail() {
      var d = S.detail, p = d.period, draft = p.status === 'draft';
      var R = d.rules || { terlambat: 30000, lembur: 30000, tidak_masuk: 60000, izin: 60000 };
      function cell(amount, days, extra) {
        var sub = days ? '<div class="hp-muted">' + days + ' hari' + (extra || '') + '</div>' : (extra ? '<div class="hp-muted">' + extra.replace(/^ \+ /, '') + '</div>' : '');
        return '<td class="hp-num">' + (amount ? rp(amount) : '<span class="hp-muted">–</span>') + sub + '</td>';
      }
      var actions = '';
      if (draft) {
        actions = '<button type="button" class="hp-btn" data-act="attendance">' + ic('calendar') + 'Absensi</button>' +
          '<button type="button" class="hp-btn hp-btn-danger-ghost" data-act="delete">' + ic('trash') + 'Hapus</button>' +
          '<button type="button" class="hp-btn hp-btn-primary" data-act="finalize">' + ic('lock') + 'Finalisasi</button>';
      } else if (p.status === 'final') {
        actions = '<button type="button" class="hp-btn" data-act="reopen">' + ic('unlock') + 'Buka Kembali</button>' +
          '<button type="button" class="hp-btn hp-btn-primary" data-act="pay">' + ic('pay') + 'Tandai Dibayar</button>';
      }
      var info = draft ?
        '<div class="hp-alert hp-alert-info">' + ic('refresh') + '<span>Periode masih <strong>draft</strong>: gaji pokok, karyawan, absensi, dan cuti Izin selalu dihitung ulang dari data terbaru setiap halaman ini dibuka. ' +
        'Tunjangan dan potongan lain diisi lewat tombol edit. Aturan: terlambat −' + rp(R.terlambat) + '/hari, lembur +' + rp(R.lembur) + '/hari, tidak masuk & izin −' + rp(R.tidak_masuk) + '/hari.</span></div>' :
        p.status === 'final' ?
          '<div class="hp-alert hp-alert-info">' + ic('lock') + '<span>Rincian sudah <strong>dikunci</strong>. Tandai dibayar untuk mencatat pengeluaran gaji ke modul Finance.</span></div>' :
          '<div class="hp-alert hp-alert-success">' + ic('pay') + '<span>Dibayar pada <strong>' + fmtDate(p.tgl_bayar) + '</strong>' +
          (d.finance ? ' dan tercatat di Finance dengan kode <strong>' + esc(d.finance.kode_transaksi) + '</strong>.' : '. Transaksi Finance terkait tidak ditemukan (mungkin sudah dihapus di modul Finance).') + '</span></div>';
      var warn = (d.warnings && d.warnings.length) ? '<div class="hp-alert hp-alert-warn">' + ic('alert') + '<span>' + d.warnings.map(esc).join('<br>') + '</span></div>' : '';

      var rows = d.items.length ? d.items.map(function (it) {
        return '<tr>' +
          '<td><strong>' + esc(it.nama_lengkap) + '</strong><div class="hp-muted">' + esc(it.nik) + (it.jabatan ? ' · ' + esc(it.jabatan) : '') + '</div>' +
          (it.keterangan ? '<div class="hp-note">' + esc(it.keterangan) + '</div>' : '') + '</td>' +
          '<td class="hp-num">' + rp(it.gaji_pokok) + '</td>' +
          '<td class="hp-num">' + rp(it.tunjangan) + '</td>' +
          cell(it.lembur, it.hari_lembur) +
          cell(it.potongan_terlambat, it.hari_terlambat) +
          cell(it.potongan_tidak_masuk + it.potongan_izin, it.hari_tidak_masuk, it.hari_izin ? ' + ' + it.hari_izin + ' izin' : '') +
          '<td class="hp-num">' + (it.potongan_lain ? rp(it.potongan_lain) : '<span class="hp-muted">–</span>') + '</td>' +
          '<td class="hp-num"><strong>' + rp(it.gaji_bersih) + '</strong></td>' +
          '<td class="hp-actions">' +
          (draft ? '<button type="button" class="hp-icon-btn" data-edit="' + it.id + '" title="Edit rincian" aria-label="Edit rincian ' + esc(it.nama_lengkap) + '">' + ic('edit') + '</button>' : '') +
          '<button type="button" class="hp-icon-btn" data-slip="' + it.id + '" title="Cetak slip gaji" aria-label="Cetak slip ' + esc(it.nama_lengkap) + '">' + ic('print') + '</button></td></tr>';
      }).join('') : '<tr><td colspan="9" class="hp-empty">Belum ada karyawan Aktif. Tambahkan di menu Data Karyawan.</td></tr>';

      el.innerHTML =
        '<button type="button" class="hp-back" data-act="back">' + ic('left') + 'Semua periode</button>' +
        '<header class="hp-head"><div><h1 class="hp-title">Payroll ' + esc(p.label) + ' ' + badge(p.status) + '</h1>' +
        '<p class="hp-sub">' + fmtDate(p.tgl_mulai) + ' – ' + fmtDate(p.tgl_selesai) + ' · ' + p.hari_kerja + ' hari kerja' +
        (p.catatan ? ' · ' + esc(p.catatan) : '') + '</p></div><div class="hp-head-actions">' + actions + '</div></header>' +
        info + warn +
        '<div class="hp-stats">' +
        stat('Total pendapatan', rp(d.summary.total_pendapatan), 'gaji pokok + tunjangan + lembur') +
        stat('Total potongan', rp(d.summary.total_potongan), 'terlambat + tidak masuk + izin + lain') +
        stat('Total gaji bersih', rp(d.summary.gaji_bersih), d.items.length + ' karyawan') +
        '</div>' +
        '<section class="hp-card"><div class="hp-table-wrap"><table class="hp-table"><thead><tr>' +
        '<th>Karyawan</th><th class="hp-num">Gaji Pokok</th><th class="hp-num">Tunjangan</th><th class="hp-num">Lembur</th>' +
        '<th class="hp-num">Terlambat</th><th class="hp-num">Tidak Masuk</th><th class="hp-num">Pot. Lain</th><th class="hp-num">Gaji Bersih</th><th></th>' +
        '</tr></thead><tbody>' + rows + '</tbody>' +
        (d.items.length ? '<tfoot><tr><td>Total</td><td class="hp-num" colspan="6"></td><td class="hp-num">' + rp(d.summary.gaji_bersih) + '</td><td></td></tr></tfoot>' : '') +
        '</table></div></section>';
    }

    function reloadDetail() {
      return openDetail(S.detail.period.id);
    }

    /** "3 hari × Rp30.000" bila nominal sesuai tarif saat ini, selain itu cukup "3 hari". */
    function times(days, rate, amount) {
      if (!days) return '';
      return days + ' hari' + (Math.abs(days * rate - amount) < 0.01 ? ' × ' + rp(rate) : '');
    }

    function openEdit(itemId) {
      var it = S.detail.items.filter(function (x) { return x.id === itemId; })[0];
      if (!it) return;
      function money(name, label, val) {
        return '<label class="hp-field"><span>' + label + '</span><input type="number" name="' + name + '" min="0" step="any" inputmode="decimal" value="' + (Number(val) || 0) + '"></label>' +
          '<p class="hp-field-error" data-err="' + name + '"></p>';
      }
      var R = S.detail.rules || { terlambat: 30000, lembur: 30000, tidak_masuk: 60000 };
      function auto(label, detail, amount, minus) {
        return '<div class="hp-kv"><span>' + esc(label) + (detail ? ' <em class="hp-muted">(' + esc(detail) + ')</em>' : '') + '</span><strong>' + (minus && amount ? '− ' : '') + rp(amount) + '</strong></div>';
      }
      var m = openModal('Rincian Gaji · ' + it.nama_lengkap,
        '<p class="hp-section">Otomatis dari Data Karyawan, Absensi &amp; Cuti</p>' +
        auto('Gaji pokok', '', it.gaji_pokok) +
        auto('Lembur', times(it.hari_lembur, R.lembur, it.lembur), it.lembur) +
        auto('Terlambat', times(it.hari_terlambat, R.terlambat, it.potongan_terlambat), it.potongan_terlambat, true) +
        auto('Tidak masuk', times(it.hari_tidak_masuk, R.tidak_masuk, it.potongan_tidak_masuk), it.potongan_tidak_masuk, true) +
        auto('Izin', times(it.hari_izin, R.tidak_masuk, it.potongan_izin), it.potongan_izin, true) +
        '<p class="hp-section">Isian manual</p>' +
        '<div class="hp-grid2">' + money('tunjangan', 'Tunjangan (Rp)', it.tunjangan) + money('potongan_lain', 'Potongan lain (Rp)', it.potongan_lain) + '</div>' +
        '<label class="hp-field"><span>Keterangan (opsional)</span><input type="text" name="keterangan" maxlength="255" value="' + esc(it.keterangan) + '" placeholder="Contoh: Kasbon, bonus proyek"></label>' +
        '<p class="hp-field-error" data-err="keterangan"></p>' +
        '<div class="hp-kv hp-kv-total"><span>Gaji bersih</span><strong data-slot="net"></strong></div>' +
        '<p class="hp-form-error" data-slot="error"></p>',
        '<button type="button" class="hp-btn" data-close>Batal</button><button type="button" class="hp-btn hp-btn-primary" data-ok>Simpan</button>');
      function val(n) { var v = parseFloat(m.querySelector('[name=' + n + ']').value); return isFinite(v) ? v : 0; }
      function preview() {
        var net = it.gaji_pokok + val('tunjangan') + it.lembur - it.potongan_terlambat - it.potongan_tidak_masuk - it.potongan_izin - val('potongan_lain');
        var out = m.querySelector('[data-slot=net]');
        out.textContent = rp(net);
        out.classList.toggle('hp-neg', net < 0);
      }
      m.addEventListener('input', preview);
      preview();
      var ok = m.querySelector('[data-ok]');
      ok.addEventListener('click', function () {
        setBusy(ok, true);
        api('', {
          action: 'update_item', item_id: it.id,
          tunjangan: m.querySelector('[name=tunjangan]').value,
          potongan_lain: m.querySelector('[name=potongan_lain]').value, keterangan: m.querySelector('[name=keterangan]').value
        }).then(function (j) { closeModal(); notify(j.message); reloadDetail(); },
          function (err) { setBusy(ok, false); showFieldErrors(m, err); });
      });
    }

    function openPay() {
      var p = S.detail.period;
      var accP = S.accounts ? Promise.resolve(S.accounts) : api('action=accounts').then(function (j) { S.accounts = j.data || []; return S.accounts; });
      accP.then(function (acc) {
        var beban = acc.filter(function (a) { return a.tipe === 'beban'; });
        var aset = acc.filter(function (a) { return a.tipe === 'aset'; });
        if (!beban.length || !aset.length) {
          notify('Akun beban atau kas belum ada di Chart of Accounts Finance.', 'error');
          return;
        }
        function opts(list, preferCode) {
          return list.map(function (a) {
            return '<option value="' + a.id + '"' + (a.kode_akun === preferCode ? ' selected' : '') + '>' + esc(a.kode_akun + ' · ' + a.nama_akun) + '</option>';
          }).join('');
        }
        var m = openModal('Tandai Dibayar · ' + p.label,
          '<div class="hp-kv hp-kv-total"><span>Total gaji bersih</span><strong>' + rp(S.detail.summary.gaji_bersih) + '</strong></div>' +
          '<label class="hp-field"><span>Tanggal bayar</span><input type="date" name="tgl_bayar" value="' + todayISO() + '"></label>' +
          '<p class="hp-field-error" data-err="tgl_bayar"></p>' +
          '<label class="hp-field"><span>Akun beban (debit)</span><select name="akun_beban_id">' + opts(beban, '501') + '</select></label>' +
          '<p class="hp-field-error" data-err="akun_beban_id"></p>' +
          '<label class="hp-field"><span>Dibayar dari akun (kredit)</span><select name="akun_kas_id">' + opts(aset, '101') + '</select></label>' +
          '<p class="hp-field-error" data-err="akun_kas_id"></p>' +
          '<p class="hp-help">Sistem akan membuat satu transaksi di modul Finance (sumber: <strong>hrm_payroll</strong>) sebesar total gaji bersih. ' +
          'Setelah dibayar, periode tidak bisa diubah lagi.</p>' +
          '<p class="hp-form-error" data-slot="error"></p>',
          '<button type="button" class="hp-btn" data-close>Batal</button><button type="button" class="hp-btn hp-btn-primary" data-ok>Tandai Dibayar</button>');
        var ok = m.querySelector('[data-ok]');
        ok.addEventListener('click', function () {
          setBusy(ok, true);
          api('', {
            action: 'pay', id: p.id, tgl_bayar: m.querySelector('[name=tgl_bayar]').value,
            akun_beban_id: +m.querySelector('[name=akun_beban_id]').value, akun_kas_id: +m.querySelector('[name=akun_kas_id]').value
          }).then(function (j) { closeModal(); notify(j.message); reloadDetail(); },
            function (err) { setBusy(ok, false); showFieldErrors(m, err); });
        });
      }, function (e) { notify(e.message, 'error'); });
    }

    function printSlip(itemId) {
      var d = S.detail, p = d.period;
      var it = d.items.filter(function (x) { return x.id === itemId; })[0];
      if (!it) return;
      var w = window.open('', '_blank');
      if (!w) { notify('Pop-up diblokir browser. Izinkan pop-up untuk mencetak slip.', 'error'); return; }
      var R = d.rules || { terlambat: 30000, lembur: 30000, tidak_masuk: 60000 };
      function paren(t) { return t ? ' (' + t + ')' : ''; }
      function row(label, val, strong) {
        return '<tr><td>' + esc(label) + '</td><td class="n">' + (strong ? '<strong>' + rp(val) + '</strong>' : rp(val)) + '</td></tr>';
      }
      w.document.write('<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Slip Gaji ' + esc(it.nama_lengkap) + ' - ' + esc(p.label) + '</title>' +
        '<style>body{font-family:Arial,Helvetica,sans-serif;color:#1c2434;margin:0;padding:32px;font-size:13px}' +
        '.slip{max-width:640px;margin:0 auto;border:1px solid #d6dde8;border-radius:8px;padding:28px}' +
        'h1{font-size:18px;margin:0}h2{font-size:13px;margin:22px 0 6px;text-transform:uppercase;letter-spacing:.04em;color:#6b7280}' +
        '.top{display:flex;justify-content:space-between;border-bottom:2px solid #0b1a3a;padding-bottom:12px;margin-bottom:14px}' +
        '.muted{color:#6b7280}table{width:100%;border-collapse:collapse}td{padding:6px 0;border-bottom:1px solid #eef1f6}.n{text-align:right;white-space:nowrap}' +
        '.info td{border:none;padding:2px 0}.net{margin-top:18px;background:#f2f5fa;border-radius:6px;padding:12px 14px;display:flex;justify-content:space-between;font-size:15px}' +
        '.foot{margin-top:28px;font-size:11px;color:#6b7280}@media print{body{padding:0}.slip{border:none}.no-print{display:none}}</style></head><body>' +
        '<div class="slip"><div class="top"><div><h1>SLIP GAJI</h1><div class="muted">DICO Community</div></div>' +
        '<div style="text-align:right"><strong>' + esc(p.label) + '</strong><div class="muted">' + fmtDate(p.tgl_mulai) + ' – ' + fmtDate(p.tgl_selesai) + '</div></div></div>' +
        '<table class="info"><tr><td class="muted" style="width:120px">Nama</td><td><strong>' + esc(it.nama_lengkap) + '</strong></td></tr>' +
        '<tr><td class="muted">NIK</td><td>' + esc(it.nik) + '</td></tr>' +
        '<tr><td class="muted">Jabatan</td><td>' + esc(it.jabatan || '–') + '</td></tr>' +
        '<tr><td class="muted">Departemen</td><td>' + esc(it.departemen || '–') + '</td></tr></table>' +
        '<h2>Pendapatan</h2><table>' + row('Gaji pokok', it.gaji_pokok) + row('Tunjangan', it.tunjangan) +
        row('Lembur' + paren(times(it.hari_lembur, R.lembur, it.lembur)), it.lembur) + row('Total pendapatan', it.total_pendapatan, true) + '</table>' +
        '<h2>Potongan</h2><table>' +
        row('Terlambat' + paren(times(it.hari_terlambat, R.terlambat, it.potongan_terlambat)), it.potongan_terlambat) +
        row('Tidak masuk' + paren(times(it.hari_tidak_masuk, R.tidak_masuk, it.potongan_tidak_masuk)), it.potongan_tidak_masuk) +
        row('Izin' + paren(times(it.hari_izin, R.tidak_masuk, it.potongan_izin)), it.potongan_izin) +
        row('Potongan lain', it.potongan_lain) + row('Total potongan', it.total_potongan, true) + '</table>' +
        '<div class="net"><span>Gaji bersih diterima</span><strong>' + rp(it.gaji_bersih) + '</strong></div>' +
        (it.keterangan ? '<p class="muted">Keterangan: ' + esc(it.keterangan) + '</p>' : '') +
        '<div class="foot">Status: ' + esc((STATUS[p.status] || {}).label || p.status) + (p.tgl_bayar ? ' · Dibayar ' + fmtDate(p.tgl_bayar) : '') +
        ' · Dicetak ' + fmtDate(todayISO()) + '</div>' +
        '<p class="no-print" style="text-align:center;margin-top:20px"><button onclick="window.print()" style="padding:8px 18px;cursor:pointer">Cetak / Simpan PDF</button></p>' +
        '</div></body></html>');
      w.document.close();
      w.focus();
    }

    /* ===== aksi status ===== */
    function statusAction(act) {
      var p = S.detail.period;
      if (act === 'attendance') {
        window.location.hash = '#hrm/attendance';
      } else if (act === 'finalize') {
        confirmBox('Finalisasi ' + p.label + '?', '<p>Rincian gaji <strong>' + S.detail.items.length + ' karyawan</strong> dengan total <strong>' + rp(S.detail.summary.gaji_bersih) + '</strong> akan dikunci.</p>' +
          '<p class="hp-muted">Periode final masih bisa dibuka kembali selama belum ditandai dibayar.</p>', 'Finalisasi', false,
          function () { return api('', { action: 'finalize', id: p.id }).then(function (j) { notify(j.message); reloadDetail(); }); });
      } else if (act === 'reopen') {
        confirmBox('Buka kembali ' + p.label + '?', '<p>Status kembali menjadi <strong>draft</strong> sehingga rincian dapat diubah lagi.</p>', 'Buka Kembali', false,
          function () { return api('', { action: 'reopen', id: p.id }).then(function (j) { notify(j.message); reloadDetail(); }); });
      } else if (act === 'delete') {
        confirmBox('Hapus periode ' + p.label + '?', '<p>Periode draft beserta seluruh rinciannya akan dihapus permanen. Data karyawan dan cuti tidak terpengaruh.</p>', 'Hapus', true,
          function () { return api('', { action: 'delete', id: p.id }).then(function (j) { notify(j.message); S.detail = null; loadList(); }); });
      } else if (act === 'pay') {
        openPay();
      }
    }

    el.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target : null;
      if (!t) return;
      var a = t.closest('[data-act]');
      if (a) {
        var act = a.getAttribute('data-act');
        if (act === 'create') return openCreate();
        if (act === 'back') { S.detail = null; return loadList(); }
        return statusAction(act);
      }
      var ed = t.closest('[data-edit]');
      if (ed) return openEdit(+ed.getAttribute('data-edit'));
      var sl = t.closest('[data-slip]');
      if (sl) return printSlip(+sl.getAttribute('data-slip'));
      var op = t.closest('[data-open]');
      if (op) return openDetail(+op.getAttribute('data-open'));
    });

    loadList();
  }

  function whenReady(id) {
    var tries = 0;
    (function poll() {
      var el = document.getElementById(id);
      if (el) return mount(el);
      if (++tries < 200) setTimeout(poll, 25);
    })();
  }

  return { seq: 0, whenReady: whenReady };
})();

function pageHrmPayroll() {
  var id = 'hp-root-' + (++HrmPayroll.seq);
  HrmPayroll.whenReady(id);
  return '<div id="' + id + '" class="hp"><p class="hp-empty">Memuat payroll…</p></div>';
}
