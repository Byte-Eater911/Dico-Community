/* ============================================================
   DICO ERP - HRM Absensi
   Dimuat saat rute #hrm/attendance dibuka (lihat bagian akhir hrm.js).
   API : HRM_API_BASE + 'manage_attendance.php'
   Gaya: payroll.css (kelas "hp-" dipakai bersama, kelas khusus "ha-")
   ============================================================ */
var HrmAttendance = (function () {
  var API = (typeof HRM_API_BASE !== 'undefined' ? HRM_API_BASE : 'modules/hrm/api/') + 'manage_attendance.php';
  var DAYS = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
  var MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  var STATUS = [
    { v: 'hadir', label: 'Hadir', cls: 'ha-s-hadir' },
    { v: 'terlambat', label: 'Terlambat', cls: 'ha-s-late' },
    { v: 'tidak_masuk', label: 'Tidak Masuk', cls: 'ha-s-absent' }
  ];
  var ICONS = {
    left: '<polyline points="15 18 9 12 15 6"/>',
    right: '<polyline points="9 18 15 12 9 6"/>',
    check: '<polyline points="20 6 9 17 4 12"/>',
    alert: '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    lock: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    x: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
    pay: '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>'
  };

  function ic(n, s) {
    s = s || 16;
    return '<svg width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[n] || '') + '</svg>';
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
  function iso(d) {
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
  }
  function today() { return iso(new Date()); }
  function shift(dateStr, days) {
    var p = dateStr.split('-');
    var d = new Date(+p[0], +p[1] - 1, +p[2]);
    d.setDate(d.getDate() + days);
    return iso(d);
  }
  function longDate(dateStr, weekday) {
    var p = dateStr.split('-');
    return (weekday ? DAYS[weekday] + ', ' : '') + (+p[2]) + ' ' + MONTHS[+p[1] - 1] + ' ' + p[0];
  }
  function notify(msg, type) { if (typeof toast === 'function') toast(msg, type || 'success'); }

  function api(query, body) {
    var opts = { method: body ? 'POST' : 'GET', headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    return fetch(API + (query ? '?' + query : ''), opts).then(function (res) {
      return res.text().then(function (txt) {
        var json = null;
        try { json = txt ? JSON.parse(txt) : null; } catch (e) { /* bukan JSON */ }
        if (!json || typeof json.success !== 'boolean') {
          throw new Error('Respons server tidak valid (HTTP ' + res.status + '). Pastikan Apache/PHP aktif dan file manage_attendance.php ada.');
        }
        if (!json.success) {
          var err = new Error(json.message || 'Permintaan gagal.');
          err.errors = json.errors || {};
          throw err;
        }
        return json;
      });
    }, function () { throw new Error('Tidak dapat menghubungi server. Pastikan Apache berjalan.'); });
  }

  /* ---------- dialog konfirmasi ringan ---------- */
  function confirmDiscard(onYes) {
    var bg = document.createElement('div');
    bg.className = 'hp-modal-backdrop';
    bg.innerHTML = '<div class="hp-modal" role="dialog" aria-modal="true" aria-labelledby="ha-c-title">' +
      '<div class="hp-modal-head"><h2 id="ha-c-title">Perubahan belum disimpan</h2></div>' +
      '<div class="hp-modal-body"><p class="ha-p">Absensi yang sudah diubah di tanggal ini belum disimpan. Buang perubahan dan lanjutkan?</p></div>' +
      '<div class="hp-modal-foot"><button type="button" class="hp-btn" data-no>Kembali</button>' +
      '<button type="button" class="hp-btn hp-btn-danger" data-yes>Buang Perubahan</button></div></div>';
    document.body.appendChild(bg);
    function close() { bg.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    document.addEventListener('keydown', onKey);
    bg.querySelector('[data-no]').addEventListener('click', close);
    bg.querySelector('[data-yes]').addEventListener('click', function () { close(); onYes(); });
    bg.querySelector('[data-no]').focus();
  }

  function mount(el) {
    var S = { tab: 'day', date: today(), month: today().slice(0, 7), day: null, recap: null, edits: {}, loading: true, error: null, saving: false };

    function dirtyCount() { return Object.keys(S.edits).length; }
    function guard(fn) { if (dirtyCount()) confirmDiscard(function () { S.edits = {}; fn(); }); else fn(); }

    function shell(inner) {
      el.innerHTML =
        '<header class="hp-head"><div><h1 class="hp-title">Absensi</h1>' +
        '<p class="hp-sub">Catat kehadiran harian. Tanggal tanpa catatan dianggap hadir. Hasilnya otomatis dipakai di Payroll.</p></div>' +
        '<div class="ha-tabs" role="tablist">' +
        '<button type="button" role="tab" class="ha-tab' + (S.tab === 'day' ? ' is-active' : '') + '" aria-selected="' + (S.tab === 'day') + '" data-tab="day">Harian</button>' +
        '<button type="button" role="tab" class="ha-tab' + (S.tab === 'recap' ? ' is-active' : '') + '" aria-selected="' + (S.tab === 'recap') + '" data-tab="recap">Rekap Bulanan</button>' +
        '</div></header>' + inner;
    }

    /* ===== Harian ===== */
    function loadDay() {
      S.loading = true; S.error = null; S.edits = {}; renderDay();
      api('action=day&date=' + encodeURIComponent(S.date)).then(function (j) {
        S.day = j.data; S.loading = false; renderDay();
      }, function (e) { S.loading = false; S.error = e.message; renderDay(); });
    }

    function rowState(r) {
      var e = S.edits[r.employee_id];
      return e ? e : { status: r.status, lembur: r.lembur, keterangan: r.keterangan };
    }

    function renderDay() {
      var d = S.day;
      var controls =
        '<div class="ha-toolbar">' +
        '<div class="ha-datenav"><button type="button" class="hp-icon-btn" data-nav="-1" aria-label="Hari sebelumnya">' + ic('left') + '</button>' +
        '<input type="date" class="ha-date" value="' + esc(S.date) + '" aria-label="Tanggal absensi">' +
        '<button type="button" class="hp-icon-btn" data-nav="1" aria-label="Hari berikutnya">' + ic('right') + '</button>' +
        (S.date !== today() ? '<button type="button" class="hp-btn hp-btn-sm" data-nav="today">Hari ini</button>' : '') + '</div>' +
        (d && !S.loading ? '<strong class="ha-daylabel">' + esc(longDate(d.date, d.weekday)) + '</strong>' : '') +
        '</div>';
      var body;
      if (S.loading) body = '<p class="hp-empty">Memuat absensi…</p>';
      else if (S.error) body = '<div class="hp-alert hp-alert-error">' + ic('alert') + '<span>' + esc(S.error) + '</span></div>';
      else {
        var locked = !!d.locked;
        var notes = '';
        if (locked) notes += '<div class="hp-alert hp-alert-info">' + ic('lock') + '<span>Tanggal ini sudah masuk payroll <strong>' + esc(d.locked.periode) + '</strong> (' + esc(d.locked.status) + '), jadi absensi tidak bisa diubah. Buka kembali periode payroll bila perlu koreksi.</span></div>';
        if (d.weekday >= 6) notes += '<div class="hp-alert hp-alert-warn">' + ic('alert') + '<span>Hari ini ' + DAYS[d.weekday] + '. Biasanya hanya perlu dicatat bila ada yang lembur.</span></div>';
        var rules = '<div class="ha-rules"><span class="ha-chip ha-s-late">Terlambat −' + rp(d.rules.terlambat) + '</span>' +
          '<span class="ha-chip ha-s-absent">Tidak masuk −' + rp(d.rules.tidak_masuk) + '</span>' +
          '<span class="ha-chip ha-s-ot">Lembur +' + rp(d.rules.lembur) + '</span>' +
          '<span class="ha-chip">Izin disetujui −' + rp(d.rules.izin) + '</span></div>';
        var rows = d.rows.length ? d.rows.map(function (r) {
          var st = rowState(r);
          var dirty = !!S.edits[r.employee_id];
          var seg = STATUS.map(function (o) {
            var on = st.status === o.v;
            return '<button type="button" class="ha-seg ' + o.cls + (on ? ' is-on' : '') + '" data-status="' + o.v + '" data-emp="' + r.employee_id + '" aria-pressed="' + on + '"' + (locked || r.cuti ? ' disabled' : '') + '>' + o.label + '</button>';
          }).join('');
          var leave = r.cuti ? '<span class="ha-leave' + (r.cuti === 'izin' ? ' ha-leave-izin' : '') + '">' + esc(r.cuti_label) + ' disetujui' + (r.cuti === 'izin' ? ' · dipotong ' + rp(d.rules.izin) : ' · tidak dipotong') + '</span>' : '';
          var off = locked || !!r.cuti;
          return '<tr class="' + (dirty ? 'ha-dirty' : '') + '">' +
            '<td><strong>' + esc(r.nama_lengkap) + '</strong><div class="hp-muted">' + esc(r.jabatan || r.nik) + (r.status_karyawan !== 'Aktif' ? ' · ' + esc(r.status_karyawan) : '') + '</div>' + leave + '</td>' +
            '<td><div class="ha-segs" role="group" aria-label="Kehadiran ' + esc(r.nama_lengkap) + '">' + seg + '</div>' +
            (r.cuti ? '<div class="ha-hint">Sedang cuti, absensi tidak dihitung</div>' : st.status === '' ? '<div class="ha-hint">Belum dicatat (dianggap hadir)</div>' : '') + '</td>' +
            '<td class="ha-center"><label class="ha-check"><input type="checkbox" data-lembur="' + r.employee_id + '"' + (st.lembur ? ' checked' : '') +
            (off || st.status === 'tidak_masuk' ? ' disabled' : '') + '><span>Lembur</span></label></td>' +
            '<td><input type="text" class="ha-note" maxlength="255" data-note="' + r.employee_id + '" value="' + esc(st.keterangan) + '" placeholder="Keterangan"' + (off ? ' disabled' : '') + '></td></tr>';
        }).join('') : '<tr><td colspan="4" class="hp-empty">Belum ada karyawan Aktif.</td></tr>';
        var n = dirtyCount();
        body = notes + rules +
          '<section class="hp-card"><div class="hp-table-wrap"><table class="hp-table ha-table"><thead><tr><th>Karyawan</th><th>Kehadiran</th><th class="ha-center">Lembur</th><th>Keterangan</th></tr></thead>' +
          '<tbody>' + rows + '</tbody></table></div>' +
          (locked ? '' : '<div class="ha-savebar"><button type="button" class="hp-btn" data-act="all-present">' + ic('check') + 'Tandai yang kosong: Hadir</button>' +
            '<span class="ha-dirty-info">' + (n ? n + ' perubahan belum disimpan' : 'Tidak ada perubahan') + '</span>' +
            '<button type="button" class="hp-btn hp-btn-primary" data-act="save"' + (n && !S.saving ? '' : ' disabled') + '>' + (S.saving ? 'Menyimpan…' : 'Simpan Absensi') + '</button></div>') +
          '</section>';
      }
      shell(controls + body);
    }

    function edit(empId, patch) {
      var r = S.day.rows.filter(function (x) { return x.employee_id === empId; })[0];
      if (!r) return;
      var st = rowState(r);
      var next = { status: st.status, lembur: st.lembur, keterangan: st.keterangan };
      for (var k in patch) next[k] = patch[k];
      if (next.status === 'tidak_masuk') next.lembur = false;
      if ((next.lembur || next.keterangan.trim() !== '') && next.status === '') next.status = 'hadir'; // ada lembur/keterangan = ada catatan
      if (next.status === r.status && next.lembur === r.lembur && next.keterangan === r.keterangan) delete S.edits[empId];
      else S.edits[empId] = next;
    }

    function save() {
      var rows = Object.keys(S.edits).map(function (id) {
        var e = S.edits[id];
        return { employee_id: +id, status: e.status, lembur: e.lembur, keterangan: e.keterangan };
      });
      if (!rows.length) return;
      S.saving = true; renderDay();
      api('', { action: 'save_day', date: S.date, rows: rows }).then(function (j) {
        S.saving = false; notify(j.message); loadDay();
      }, function (e) {
        S.saving = false; renderDay();
        var first = e.errors && Object.keys(e.errors).length ? e.errors[Object.keys(e.errors)[0]] : '';
        notify(first || e.message, 'error');
      });
    }

    /* ===== Rekap ===== */
    function loadRecap() {
      S.loading = true; S.error = null; renderRecap();
      api('action=recap&month=' + encodeURIComponent(S.month)).then(function (j) {
        S.recap = j.data; S.loading = false; renderRecap();
      }, function (e) { S.loading = false; S.error = e.message; renderRecap(); });
    }

    function renderRecap() {
      var d = S.recap;
      var controls = '<div class="ha-toolbar"><label class="ha-monthlabel">Bulan <input type="month" class="ha-month" value="' + esc(S.month) + '"></label>' +
        (d && !S.loading ? '<span class="hp-muted">' + d.hari_kerja + ' hari kerja (Senin–Jumat)</span>' : '') + '</div>';
      var body;
      if (S.loading) body = '<p class="hp-empty">Memuat rekap…</p>';
      else if (S.error) body = '<div class="hp-alert hp-alert-error">' + ic('alert') + '<span>' + esc(S.error) + '</span></div>';
      else {
        var link = d.payroll ?
          '<div class="hp-alert hp-alert-info">' + ic('pay') + '<span>Payroll ' + esc(d.label) + ' sudah dibuat (' + esc(d.payroll.status) + '). ' +
          '<a href="#hrm/payroll" class="ha-link">Buka Payroll</a></span></div>' :
          '<div class="hp-alert hp-alert-info">' + ic('pay') + '<span>Belum ada payroll untuk ' + esc(d.label) + '. Nominal di bawah adalah estimasi yang akan masuk ke payroll. ' +
          '<a href="#hrm/payroll" class="ha-link">Buka Payroll</a></span></div>';
        function n(v, cls) { return '<td class="hp-num">' + (v ? '<span class="' + (cls || '') + '">' + v + '</span>' : '<span class="hp-muted">0</span>') + '</td>'; }
        var rows = d.rows.length ? d.rows.map(function (r) {
          return '<tr><td><strong>' + esc(r.nama_lengkap) + '</strong><div class="hp-muted">' + esc(r.jabatan || r.nik) + (r.status_karyawan !== 'Aktif' ? ' · ' + esc(r.status_karyawan) : '') + '</div></td>' +
            n(r.dicatat) + n(r.terlambat, 'ha-t-late') + n(r.tidak_masuk, 'ha-t-absent') + n(r.izin, 'ha-t-absent') + n(r.cuti_lain) + n(r.lembur, 'ha-t-ot') +
            '<td class="hp-num">' + (r.nominal_lembur ? '+' + rp(r.nominal_lembur) : '<span class="hp-muted">–</span>') + '</td>' +
            '<td class="hp-num">' + (r.nominal_potongan ? '−' + rp(r.nominal_potongan) : '<span class="hp-muted">–</span>') + '</td></tr>';
        }).join('') : '<tr><td colspan="9" class="hp-empty">Belum ada karyawan.</td></tr>';
        body = link +
          '<section class="hp-card"><div class="hp-table-wrap"><table class="hp-table"><thead><tr>' +
          '<th>Karyawan</th><th class="hp-num">Hari dicatat</th><th class="hp-num">Terlambat</th><th class="hp-num">Tidak Masuk</th><th class="hp-num">Izin</th>' +
          '<th class="hp-num">Sakit/Cuti</th><th class="hp-num">Lembur</th><th class="hp-num">+ Lembur</th><th class="hp-num">− Potongan</th></tr></thead>' +
          '<tbody>' + rows + '</tbody>' +
          '<tfoot><tr><td colspan="7">Total</td><td class="hp-num">+' + rp(d.total.lembur) + '</td><td class="hp-num">−' + rp(d.total.potongan) + '</td></tr></tfoot>' +
          '</table></div></section>' +
          '<p class="hp-help">Sakit dan cuti tahunan yang disetujui tidak dipotong. Hari "tidak masuk" yang tertutup cuti disetujui tidak dihitung dua kali.</p>';
      }
      shell(controls + body);
    }

    /* ===== event ===== */
    el.addEventListener('click', function (e) {
      var t = e.target;
      var tab = t.closest('[data-tab]');
      if (tab) {
        var to = tab.getAttribute('data-tab');
        if (to !== S.tab) guard(function () { S.tab = to; if (to === 'day') loadDay(); else loadRecap(); });
        return;
      }
      var nav = t.closest('[data-nav]');
      if (nav) {
        var v = nav.getAttribute('data-nav');
        guard(function () { S.date = v === 'today' ? today() : shift(S.date, +v); loadDay(); });
        return;
      }
      var seg = t.closest('[data-status]');
      if (seg && !seg.disabled) {
        var id = +seg.getAttribute('data-emp');
        var r = S.day.rows.filter(function (x) { return x.employee_id === id; })[0];
        var cur = rowState(r).status;
        var val = seg.getAttribute('data-status');
        edit(id, { status: cur === val ? '' : val }); // klik lagi = kosongkan
        renderDay();
        return;
      }
      var act = t.closest('[data-act]');
      if (act) {
        var a = act.getAttribute('data-act');
        if (a === 'save') save();
        if (a === 'all-present') {
          S.day.rows.forEach(function (r) { if (rowState(r).status === '' && !r.cuti) edit(r.employee_id, { status: 'hadir' }); });
          renderDay();
        }
      }
    });
    el.addEventListener('change', function (e) {
      var t = e.target;
      if (t.classList.contains('ha-date') && t.value) {
        var v = t.value;
        guard(function () { S.date = v; loadDay(); });
        if (dirtyCount()) t.value = S.date;
      } else if (t.classList.contains('ha-month') && t.value) {
        S.month = t.value; loadRecap();
      } else if (t.hasAttribute('data-lembur')) {
        edit(+t.getAttribute('data-lembur'), { lembur: t.checked });
        renderDay();
      }
    });
    el.addEventListener('input', function (e) {
      var t = e.target;
      if (t.hasAttribute('data-note')) {
        edit(+t.getAttribute('data-note'), { keterangan: t.value });
        // jangan render ulang saat mengetik (agar fokus tidak hilang); perbarui info & tombol saja
        var n = dirtyCount();
        var info = el.querySelector('.ha-dirty-info');
        var btn = el.querySelector('[data-act=save]');
        if (info) info.textContent = n ? n + ' perubahan belum disimpan' : 'Tidak ada perubahan';
        if (btn) btn.disabled = !n;
        var tr = t.closest('tr');
        if (tr) tr.classList.toggle('ha-dirty', !!S.edits[+t.getAttribute('data-note')]);
      }
    });

    loadDay();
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

function pageHrmAttendance() {
  var id = 'ha-root-' + (++HrmAttendance.seq);
  HrmAttendance.whenReady(id);
  return '<div id="' + id + '" class="hp"><p class="hp-empty">Memuat absensi…</p></div>';
}
