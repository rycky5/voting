/**
 * @file voting_system.js
 * Modern interaction: card selection + bar animation.
 */
(function (Drupal) {
  'use strict';

  // ─── Card-selection on voting page ────────────────────────────────────────
  Drupal.behaviors.vsOptionSelect = {
    attach(context) {
      const grid = context.querySelector('#vs-option-grid');
      if (!grid) return;

      const voteBtn  = context.querySelector('#vs-vote-btn');
      const hintEl   = context.querySelector('#vs-hint');
      const drupalForm = context.querySelector('#vs-drupal-form');

      let selectedId = null;

      function selectOption(card) {
        // deselect all
        grid.querySelectorAll('.vs-option').forEach(c => c.classList.remove('is-selected'));

        // select clicked
        card.classList.add('is-selected');
        selectedId = card.dataset.optionId;

        // enable submit
        if (voteBtn) {
          voteBtn.disabled = false;
          voteBtn.setAttribute('aria-label', 'Submit your vote');
        }
        if (hintEl) {
          hintEl.innerHTML = '<strong>' + card.querySelector('.vs-option__name').textContent.trim() + '</strong> selected';
        }

        // sync hidden Drupal radio
        if (drupalForm) {
          const radio = drupalForm.querySelector('input[type="radio"][value="' + selectedId + '"]');
          if (radio) radio.checked = true;
        }
      }

      // Click
      grid.querySelectorAll('.vs-option').forEach(card => {
        card.addEventListener('click', () => selectOption(card));
        // Keyboard (Space / Enter)
        card.addEventListener('keydown', e => {
          if (e.key === ' ' || e.key === 'Enter') {
            e.preventDefault();
            selectOption(card);
          }
        });
      });

      // Vote button click → submit the hidden Drupal form
      if (voteBtn) {
        voteBtn.addEventListener('click', () => {
          if (!selectedId) return;

          // Visual feedback first
          voteBtn.disabled = true;
          voteBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="animation:spin .7s linear infinite"><circle cx="12" cy="12" r="10" stroke-dasharray="32" stroke-dashoffset="10"/></svg> Submitting…';

          if (drupalForm) {
            // Keep form hidden — display:none fields ARE still submitted
            const submitBtn = drupalForm.querySelector('input[type="submit"], button[type="submit"]');
            if (submitBtn) {
              submitBtn.click();
            } else {
              // Fallback: find the <form> element and submit it directly
              const formEl = drupalForm.querySelector('form');
              if (formEl) formEl.submit();
            }
          }
        });
      }
    }
  };

  // ─── Animated progress bars on results page ────────────────────────────────
  Drupal.behaviors.vsBarAnimation = {
    attach(context) {
      const bars = context.querySelectorAll('.vs-bar__fill[data-pct]');
      if (!bars.length) return;

      // Run animation after a short paint delay
      requestAnimationFrame(() => {
        setTimeout(() => {
          bars.forEach(bar => {
            const pct = parseFloat(bar.dataset.pct) || 0;
            bar.style.width = pct + '%';
          });
        }, 120);
      });
    }
  };

}(Drupal));
