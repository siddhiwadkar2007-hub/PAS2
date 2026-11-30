/* Practical Assessment System - Dashboard, Theme, Loading & Table Search JS */

document.addEventListener('DOMContentLoaded', function () {
  // Theme Switching Logic (Global Event Delegation)
  function updateThemeUI(theme) {
    const themeIcons = document.querySelectorAll('#themeIcon, .theme-icon, #themeToggleBtn i, #themeToggle i');
    const themeTexts = document.querySelectorAll('#themeText, .theme-text');

    if (theme === 'dark') {
      themeIcons.forEach(icon => {
        icon.className = 'bi bi-sun-fill text-warning';
      });
      themeTexts.forEach(text => {
        text.textContent = 'Light Mode';
      });
    } else {
      themeIcons.forEach(icon => {
        icon.className = 'bi bi-moon-stars-fill text-dark';
      });
      themeTexts.forEach(text => {
        text.textContent = 'Dark Mode';
      });
    }
  }

  const currentTheme = localStorage.getItem('erp_theme') || 'light';
  document.documentElement.setAttribute('data-theme', currentTheme);
  updateThemeUI(currentTheme);

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('#themeToggleBtn, #themeToggle, .theme-toggle-btn, .theme-btn');
    if (btn) {
      e.preventDefault();
      let activeTheme = document.documentElement.getAttribute('data-theme') || 'light';
      let newTheme = (activeTheme === 'dark') ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', newTheme);
      localStorage.setItem('erp_theme', newTheme);
      updateThemeUI(newTheme);
    }
  });

  // Sidebar Toggle & Mobile Backdrop
  const sidebarCollapse = document.getElementById('sidebarCollapse');
  const sidebar = document.getElementById('sidebar');

  let backdrop = document.querySelector('.sidebar-backdrop');
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.className = 'sidebar-backdrop';
    document.body.appendChild(backdrop);
  }

  function toggleSidebar() {
    if (!sidebar) return;
    sidebar.classList.toggle('active');
    if (window.innerWidth <= 991) {
      if (sidebar.classList.contains('active')) {
        backdrop.classList.add('show');
        document.body.style.overflow = 'hidden';
      } else {
        backdrop.classList.remove('show');
        document.body.style.overflow = '';
      }
    }
  }

  if (sidebarCollapse) {
    sidebarCollapse.addEventListener('click', function (e) {
      e.stopPropagation();
      toggleSidebar();
    });
  }

  if (backdrop) {
    backdrop.addEventListener('click', function () {
      if (sidebar && sidebar.classList.contains('active')) {
        sidebar.classList.remove('active');
        backdrop.classList.remove('show');
        document.body.style.overflow = '';
      }
    });
  }

  // Close sidebar on mobile link click
  if (sidebar) {
    sidebar.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', function () {
        if (window.innerWidth <= 991 && !this.classList.contains('dropdown-toggle')) {
          sidebar.classList.remove('active');
          if (backdrop) backdrop.classList.remove('show');
          document.body.style.overflow = '';
        }
      });
    });
  }

  // Universal Class -> Semester Dropdown Filtering for All Search Bars and Forms
  window.filterSemestersForClassSelect = function (classSelectElem) {
    if (!classSelectElem) return;

    // Find the enclosing form, card, or container
    const container = classSelectElem.closest('form') || classSelectElem.closest('.card-custom') || classSelectElem.closest('.container-fluid') || document;

    // Locate matching Semester select element
    let semSelect = container.querySelector('select[name="semester_id"]') ||
                    container.querySelector('select[name="sem_id"]') ||
                    container.querySelector('select[name="semester"]') ||
                    container.querySelector('#semester_id') ||
                    container.querySelector('#st_semester_id') ||
                    container.querySelector('#gfm_semester_id') ||
                    container.querySelector('#ct_semester_id') ||
                    container.querySelector('#semesterSelect');

    if (!semSelect) return;

    const classVal = (classSelectElem.value || '').toUpperCase().trim();

    const semMap = {
      'FY': [1, 2],
      'SY': [3, 4],
      'TY': [5, 6],
      'BY': [7, 8]
    };

    const targetSemNums = semMap[classVal] || null;
    const options = semSelect.querySelectorAll('option');
    let hasSelectedValid = false;

    options.forEach(opt => {
      // Keep placeholders like "-- Select Semester --" or "-- All Semesters --" or "0" or "" visible
      if (!opt.value || opt.value === '0' || opt.value === '') {
        opt.hidden = false;
        opt.disabled = false;
        opt.style.display = '';
        return;
      }

      // Determine numerical semester number (e.g., Semester 1 -> 1, sem_number 2 -> 2)
      let semNum = parseInt(opt.dataset.semNum || opt.value);
      if (isNaN(semNum) || semNum <= 0 || semNum > 8) {
        const matches = opt.textContent.match(/\d+/);
        semNum = matches ? parseInt(matches[0]) : 0;
      }

      if (!targetSemNums || (semNum > 0 && targetSemNums.includes(semNum))) {
        opt.hidden = false;
        opt.disabled = false;
        opt.style.display = '';
        if (opt.selected) hasSelectedValid = true;
      } else {
        opt.hidden = true;
        opt.disabled = true;
        opt.style.display = 'none';
        if (opt.selected) opt.selected = false;
      }
    });

    // If currently selected option got hidden/disabled, default to first visible semester option
    if (classVal && targetSemNums && !hasSelectedValid) {
      let firstValidOpt = Array.from(options).find(opt => !opt.disabled && opt.value && opt.value !== '0');
      if (firstValidOpt) {
        semSelect.value = firstValidOpt.value;
      }
    }
  };

  // Auto-bind event listeners to all Class dropdowns on page ready
  window.initUniversalClassSemesterFilter = function () {
    const classSelects = document.querySelectorAll('select[name="class_code"], select[name="class"], select[id*="class_code"], select[id*="classSelect"], select[id*="class_code_select"]');

    classSelects.forEach(select => {
      if (select.dataset.semFilterBound === 'true') return;
      select.dataset.semFilterBound = 'true';

      select.addEventListener('change', function () {
        window.filterSemestersForClassSelect(this);
      });

      // Filter options on initial load if class is selected
      if (select.value) {
        window.filterSemestersForClassSelect(select);
      }
    });
  };

  // Run filter setup on DOM ready
  window.initUniversalClassSemesterFilter();

  // Dynamic Academic Year -> Semester -> Subject -> Batch Cascade
  const yearSelect = document.getElementById('academicYearSelect');
  const semSelect = document.getElementById('semesterSelect');
  const subjectSelect = document.getElementById('subjectSelect');
  const batchSelect = document.getElementById('batchSelect');

  if (yearSelect && semSelect) {
    yearSelect.addEventListener('change', function () {
      const year = this.value;
      semSelect.innerHTML = '<option value="">-- Select Semester --</option>';
      if (subjectSelect) subjectSelect.innerHTML = '<option value="">-- Select Subject --</option>';
      if (batchSelect) batchSelect.innerHTML = '<option value="">-- Select Batch --</option>';

      if (year === '1' || year === '2025-26') {
        semSelect.innerHTML += '<option value="1">Semester 1</option><option value="2">Semester 2</option>';
      } else if (year === '2' || year === '2026-27') {
        semSelect.innerHTML += '<option value="3">Semester 3</option><option value="4">Semester 4</option>';
      } else {
        for (let i = 1; i <= 8; i++) {
          semSelect.innerHTML += `<option value="${i}">Semester ${i}</option>`;
        }
      }
    });
  }

  // Auto-attach form submit loading state
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function (e) {
      if (form.getAttribute('data-no-loader') === 'true') return;
      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn && !submitBtn.disabled) {
        const originalText = submitBtn.innerHTML;
        submitBtn.setAttribute('data-original-text', originalText);
        submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Processing...`;
        submitBtn.disabled = true;
        
        // Re-enable safety timeout
        setTimeout(() => {
          if (submitBtn.disabled && submitBtn.getAttribute('data-original-text')) {
            submitBtn.innerHTML = submitBtn.getAttribute('data-original-text');
            submitBtn.disabled = false;
          }
        }, 8000);
      }
    });
  // Automatically move Bootstrap modals to <body> when shown to prevent z-index stacking issues & faded backdrop overlay
  document.addEventListener('show.bs.modal', function (e) {
    if (e.target && e.target.parentElement !== document.body) {
      document.body.appendChild(e.target);
    }
  });
});

/**
 * Global Loading Spinner Utilities for Dynamic AJAX Data Fetching
 */
window.showErpLoading = function (target) {
  const container = typeof target === 'string' ? document.getElementById(target) : target;
  if (!container) return;
  
  if (container.querySelector('.erp-loading-overlay')) return;

  const overlay = document.createElement('div');
  overlay.className = 'erp-loading-overlay';
  overlay.innerHTML = `
    <div class="erp-spinner"></div>
    <span class="fs-7 fw-semibold text-muted mt-2">Loading data, please wait...</span>
  `;

  if (getComputedStyle(container).position === 'static') {
    container.style.position = 'relative';
  }
  container.appendChild(overlay);
};

window.hideErpLoading = function (target) {
  const container = typeof target === 'string' ? document.getElementById(target) : target;
  if (!container) return;

  const overlay = container.querySelector('.erp-loading-overlay');
  if (overlay) {
    overlay.classList.add('fade-out');
    setTimeout(() => overlay.remove(), 200);
  }
};

// Instant Real-time Live Table Search
document.addEventListener('input', function (e) {
  if (e.target && e.target.classList.contains('table-search-input')) {
    const filter = e.target.value.toLowerCase().trim();
    const tableId = e.target.getAttribute('data-table');
    const table = tableId ? document.getElementById(tableId) : e.target.closest('.card-custom')?.querySelector('table');
    
    if (table) {
      const rows = table.querySelectorAll('tbody tr');
      rows.forEach(row => {
        // Skip empty message rows
        if (row.cells.length === 1 && row.cells[0].hasAttribute('colspan')) return;
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
      });
    }
  }
});
