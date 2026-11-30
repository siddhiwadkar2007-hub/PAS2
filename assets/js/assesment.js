/* Practical Assessment Real-time Calculator & Marks Dropdown Display Formatter */

document.addEventListener('DOMContentLoaded', function () {
  // 1. Real-Time Score Calculation
  function attachScoreCalculator() {
    const assessmentRows = document.querySelectorAll('.assessment-row, .ass-row');

    assessmentRows.forEach(row => {
      const regSelect = row.querySelector('.regularity-select, .reg-score');
      const condSelect = row.querySelector('.conduction-select, .cond-score');
      const outSelect = row.querySelector('.output-select, .out-score');
      const vivaSelect = row.querySelector('.viva-select, .viva-score');
      const totalDisplay = row.querySelector('.total-marks-display, .total-score-display');
      const totalInput = row.querySelector('.total-marks-input');

      function calculateRowScore() {
        if (!regSelect || !condSelect || !outSelect || !vivaSelect) return;
        const reg = parseInt(regSelect.value || 0);
        const cond = parseInt(condSelect.value || 0);
        const out = parseInt(outSelect.value || 0);
        const viva = parseInt(vivaSelect.value || 0);

        const total = reg + cond + out + viva;
        if (totalDisplay) {
          if (totalDisplay.tagName === 'INPUT') {
            totalDisplay.value = total;
          } else if (totalDisplay.textContent.includes('/ 25')) {
            totalDisplay.textContent = total + ' / 25';
          } else {
            totalDisplay.textContent = total;
          }
        }
        if (totalInput) totalInput.value = total;
      }

      [regSelect, condSelect, outSelect, vivaSelect].forEach(elem => {
        if (elem && !elem.dataset.calcBound) {
          elem.dataset.calcBound = "true";
          elem.addEventListener('change', calculateRowScore);
        }
      });
    });
  }

  attachScoreCalculator();

  // 2. Marks Dropdown Overlay Formatter
  // Closed state: displays ONLY the numeric mark (e.g. 5, 10, 7, 3, 0) centered in the select box.
  // Open state: native dropdown menu shows the ENTIRE option text with words and marks.
  function initMarksDropdownFormatter() {
    const selector = [
      'select.score-input',
      'select.reg-score', 'select.cond-score', 'select.out-score', 'select.viva-score',
      'select[name*="regularity"]', 'select[name*="conduction"]', 'select[name*="output"]', 'select[name*="viva"]',
      'select.regularity-select', 'select.conduction-select', 'select.output-select', 'select.viva-select',
      'select[class*="edit-score-"]'
    ].join(',');

    const markSelects = document.querySelectorAll(selector);

    markSelects.forEach(select => {
      // Ensure all option text elements remain full descriptive text
      Array.from(select.options).forEach(opt => {
        if (opt.dataset.fullText) {
          opt.textContent = opt.dataset.fullText;
        } else {
          opt.dataset.fullText = opt.textContent.trim();
        }
      });

      if (select.dataset.overlayBound === "true") {
        updateSelectOverlay(select);
        return;
      }
      select.dataset.overlayBound = "true";

      // Ensure select is wrapped in a marks-select-wrapper
      let parent = select.parentElement;
      if (!parent.classList.contains('marks-select-wrapper')) {
        const wrapper = document.createElement('div');
        wrapper.className = 'marks-select-wrapper';
        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        parent = wrapper;
      }

      // Create overlay element if not present
      let overlay = parent.querySelector('.marks-select-overlay');
      if (!overlay) {
        overlay = document.createElement('div');
        overlay.className = 'marks-select-overlay';
        parent.appendChild(overlay);
      }

      select.classList.add('score-input-overlay-active');

      function updateOverlay() {
        overlay.textContent = (select.value !== null && select.value !== undefined) ? select.value : "";
      }

      updateOverlay();

      // Show/Hide overlay text on focus/blur
      select.addEventListener('focus', function () {
        overlay.style.opacity = '0';
      });

      select.addEventListener('blur', function () {
        overlay.style.opacity = '1';
        updateOverlay();
      });

      select.addEventListener('change', function () {
        updateOverlay();
      });

      select.addEventListener('mousedown', function () {
        overlay.style.opacity = '0';
      });

      select.addEventListener('touchstart', function () {
        overlay.style.opacity = '0';
      });
    });
  }

  function updateSelectOverlay(select) {
    const parent = select.parentElement;
    if (parent && parent.classList.contains('marks-select-wrapper')) {
      const overlay = parent.querySelector('.marks-select-overlay');
      if (overlay) {
        overlay.textContent = (select.value !== null && select.value !== undefined) ? select.value : "";
      }
    }
  }

  // Run immediately on page load
  initMarksDropdownFormatter();

  // Run again after short delay to handle any dynamically loaded rows
  setTimeout(initMarksDropdownFormatter, 100);
  setTimeout(initMarksDropdownFormatter, 500);

  // Re-run formatter when dynamic Bootstrap modals are shown
  document.addEventListener('shown.bs.modal', function () {
    initMarksDropdownFormatter();
  });
});
