(function () {
  'use strict';

  // --- 1. Mobile Sidebar & Backdrop ---
  var burger = document.getElementById('burger');
  var sb = document.getElementById('sidebar');
  var bd = document.getElementById('sideBackdrop');

  function openSidebar() {
    if (sb) sb.classList.add('open');
    if (bd) bd.classList.add('open');
    if (burger) burger.setAttribute('aria-expanded', 'true');
    if (bd) bd.setAttribute('aria-hidden', 'false');
    document.body.classList.add('sidebar-open');
  }

  function closeSidebar() {
    if (sb) sb.classList.remove('open');
    if (bd) bd.classList.remove('open');
    if (burger) burger.setAttribute('aria-expanded', 'false');
    if (bd) bd.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('sidebar-open');
  }

  if (burger && sb) {
    burger.addEventListener('click', function (e) {
      e.stopPropagation();
      if (sb.classList.contains('open')) {
        closeSidebar();
      } else {
        openSidebar();
      }
    });
  }

  if (bd) {
    bd.addEventListener('click', closeSidebar);
  }

  // Close sidebar on Escape key
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeSidebar();
      if (um) {
        var dd = um.querySelector('.user-dd');
        if (dd) dd.classList.remove('open');
      }
    }
  });

  // --- 2. User Menu Dropdown ---
  var um = document.getElementById('userMenu');
  if (um) {
    var uBtn = um.querySelector('.user-btn');
    var uDd = um.querySelector('.user-dd');
    if (uBtn && uDd) {
      uBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        uDd.classList.toggle('open');
      });
      document.addEventListener('click', function (e) {
        if (!um.contains(e.target)) {
          uDd.classList.remove('open');
        }
      });
    }
  }

  // --- 2b. Topbar Elevation on Scroll ---
  var topbar = document.querySelector('.topbar');
  if (topbar) {
    window.addEventListener('scroll', function () {
      if (window.scrollY > 10) {
        topbar.classList.add('scrolled');
      } else {
        topbar.classList.remove('scrolled');
      }
    }, { passive: true });
  }

  // --- 3. Dynamic Cascading Dropdown (Fakultas -> Program Studi) ---
  function initCascadingDropdowns() {
    var facultySelects = document.querySelectorAll('.cascade-fakultas');
    facultySelects.forEach(function (facSel) {
      var targetSelector = facSel.getAttribute('data-target');
      if (!targetSelector) return;
      var prodiSel = document.querySelector(targetSelector);
      if (!prodiSel || prodiSel.tagName !== 'SELECT') return;

      // Cache all original options if not already cached
      if (!prodiSel._cachedOptions) {
        var opts = [];
        for (var i = 0; i < prodiSel.options.length; i++) {
          var opt = prodiSel.options[i];
          opts.push({
            value: opt.value,
            text: opt.textContent,
            fakultas: opt.getAttribute('data-fakultas') || '',
            selected: opt.selected
          });
        }
        prodiSel._cachedOptions = opts;
      }

      function updateProdiOptions() {
        var selectedFakultas = facSel.value.trim();
        var currentProdiVal = prodiSel.value;
        var allOptions = prodiSel._cachedOptions;

        // Clear current options
        prodiSel.innerHTML = '';

        var hasMatch = false;
        allOptions.forEach(function (optData) {
          // Selalu sertakan opsi kosong / placeholder / "Semua"
          var isPlaceholder = (optData.value === '');
          var isMatching = !selectedFakultas || (optData.fakultas === selectedFakultas);

          if (isPlaceholder || isMatching) {
            var optEl = document.createElement('option');
            optEl.value = optData.value;
            optEl.textContent = optData.text;
            if (optData.fakultas) {
              optEl.setAttribute('data-fakultas', optData.fakultas);
            }
            if (optData.value === currentProdiVal && currentProdiVal !== '') {
              optEl.selected = true;
              hasMatch = true;
            }
            prodiSel.appendChild(optEl);
          }
        });

        // Jika prodi terpilih tidak lagi cocok dengan fakultas baru, reset
        if (!hasMatch && currentProdiVal !== '') {
          prodiSel.value = '';
        }
      }

      facSel.addEventListener('change', updateProdiOptions);
      // Run once on load to filter if fakultas already selected
      if (facSel.value) {
        updateProdiOptions();
      }
    });
  }
  initCascadingDropdowns();

  // --- 4. Konfirmasi Aksi Berbahaya: <form data-confirm="pesan"> ---
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      var msg = f.getAttribute('data-confirm');
      if (!confirm(msg || 'Apakah Anda yakin ingin melanjutkan tindakan ini?')) {
        e.preventDefault();
        return false;
      }
    });
  });

  // --- 5. Pratinjau Nama File pada Input File ---
  document.querySelectorAll('input[type=file][data-label]').forEach(function (i) {
    i.addEventListener('change', function () {
      var l = document.getElementById(i.getAttribute('data-label'));
      if (l) {
        if (i.files.length) {
          var f = i.files[0];
          var sz = (f.size / 1024).toFixed(1);
          var szStr = sz > 1024 ? (sz / 1024).toFixed(2) + ' MB' : sz + ' KB';
          l.innerHTML = '<strong>' + escapeHtml(f.name) + '</strong> <small style="color:var(--muted)">(' + szStr + ')</small>';
        } else {
          l.textContent = 'Belum ada berkas dipilih';
        }
      }
    });
  });

  // --- 6. Form Submit Visual Feedback (Loading state to avoid double clicks) ---
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      // Don't disable if form was prevented by confirm or validation
      if (e.defaultPrevented) return;
      var btn = form.querySelector('button[type="submit"]:not(.no-spin)');
      if (btn && !btn.disabled) {
        // Hanya beri delay mikro agar browser sempat mengirim POST
        setTimeout(function () {
          btn.classList.add('btn-loading');
          btn.setAttribute('aria-busy', 'true');
        }, 10);
      }
    });
  });

  // --- 7. Hitung Total Nilai Rubrik Secara Langsung ---
  var rub = document.querySelector('[data-rubrik]');
  if (rub) {
    var calc = function () {
      var total = 0, filled = 0, n = 0;
      rub.querySelectorAll('input[data-bobot]').forEach(function (i) {
        n++;
        var v = parseFloat(String(i.value).replace(',', '.'));
        var bobot = parseFloat(i.getAttribute('data-bobot')) || 0;
        if (!isNaN(v)) {
          filled++;
          total += v * bobot / 100;
        }
        var c = document.getElementById(i.getAttribute('data-kontrib'));
        if (c) {
          c.textContent = isNaN(v) ? '—' : (v * bobot / 100).toFixed(1).replace('.', ',');
        }
      });
      var t = document.getElementById('rubTotal'), k = document.getElementById('rubKelengkapan');
      if (t) t.textContent = filled ? total.toFixed(1).replace('.', ',') : '—';
      if (k) k.textContent = filled === n ? 'Semua komponen terisi' : filled + ' dari ' + n + ' komponen terisi';
    };
    rub.addEventListener('input', calc);
    calc();
  }

  // --- 8. Dismissible Alert Notice ---
  document.querySelectorAll('.alert').forEach(function (alertEl) {
    // Tambahkan tombol tutup jika belum ada
    if (!alertEl.querySelector('.alert-close')) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'alert-close';
      btn.setAttribute('aria-label', 'Tutup pemberitahuan');
      btn.innerHTML = '&times;';
      btn.addEventListener('click', function () {
        alertEl.style.opacity = '0';
        alertEl.style.transform = 'translateY(-4px)';
        setTimeout(function () {
          if (alertEl.parentNode) alertEl.parentNode.removeChild(alertEl);
        }, 200);
      });
      alertEl.appendChild(btn);
    }
  });

  // --- 9. Subtle KPI Stat Count-Up Animation ---
  var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!prefersReduced) {
    document.querySelectorAll('.stat-val').forEach(function (el) {
      var raw = (el.textContent || '').trim();
      // Hanya animasikan angka murni (integer atau desimal sederhana)
      if (!/^\d+([.,]\d+)?$/.test(raw)) return;
      var useComma = raw.indexOf(',') !== -1;
      var normalized = raw.replace(',', '.');
      var target = parseFloat(normalized);
      if (isNaN(target) || target === 0) return;

      var decimals = normalized.indexOf('.') !== -1 ? normalized.split('.')[1].length : 0;
      var duration = 480;
      var start = null;

      function step(ts) {
        if (!start) start = ts;
        var progress = Math.min((ts - start) / duration, 1);
        // easeOutCubic
        var eased = 1 - Math.pow(1 - progress, 3);
        var val = target * eased;
        var formatted = decimals > 0 ? val.toFixed(decimals) : String(Math.round(val));
        if (useComma) formatted = formatted.replace('.', ',');
        el.textContent = formatted;
        if (progress < 1) {
          requestAnimationFrame(step);
        } else {
          el.textContent = raw;
        }
      }
      requestAnimationFrame(step);
    });
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }
})();

