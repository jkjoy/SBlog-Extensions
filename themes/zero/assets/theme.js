(function () {
  'use strict';

  var STORAGE_KEY = 'sblog-zero-theme';
  var root = document.documentElement;
  var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)');

  function currentMode() {
    var attr = root.getAttribute('data-zero-theme');
    if (attr === 'dark' || attr === 'light') {
      return attr;
    }
    return prefersDark && prefersDark.matches ? 'dark' : 'light';
  }

  function updateToggleLabel(mode) {
    var label = document.querySelector('[data-zero-theme-label]');
    var btn = document.querySelector('[data-zero-theme-toggle]');
    if (label) {
      label.textContent = mode === 'dark' ? '日间' : '夜间';
    }
    if (btn) {
      btn.setAttribute('aria-pressed', mode === 'dark' ? 'true' : 'false');
    }
  }

  try {
    var saved = window.localStorage.getItem(STORAGE_KEY);
    if (saved === 'dark' || saved === 'light') {
      root.setAttribute('data-zero-theme', saved);
    }
  } catch (e) {
    // Ignore storage errors in private mode.
  }
  updateToggleLabel(currentMode());

  var toggleBtn = document.querySelector('[data-zero-theme-toggle]');
  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      var next = currentMode() === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-zero-theme', next);
      try {
        window.localStorage.setItem(STORAGE_KEY, next);
      } catch (e) {
        // Ignore storage errors.
      }
      updateToggleLabel(next);
    });
  }

  // Back-to-top triangle button
  var btt = document.getElementById('back-to-top');
  if (btt) {
    var syncBtt = function () {
      var show = (window.scrollY || document.documentElement.scrollTop || 0) > 100;
      btt.hidden = !show;
    };
    syncBtt();
    window.addEventListener('scroll', syncBtt, { passive: true });
    btt.addEventListener('click', function () {
      var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
    });
  }

  // Minimalist image lightbox for post content
  var lightbox = document.getElementById('zero-lightbox');
  var lightboxImg = lightbox ? lightbox.querySelector('[data-zero-lightbox-img]') : null;
  var lightboxClose = lightbox ? lightbox.querySelector('[data-zero-lightbox-close]') : null;

  if (lightbox && lightboxImg && document.body.getAttribute('data-zero-lightbox') === '1') {
    var openLightbox = function (src, alt) {
      lightboxImg.src = src;
      lightboxImg.alt = alt || '';
      lightbox.hidden = false;
      document.body.style.overflow = 'hidden';
      if (lightboxClose) {
        lightboxClose.focus();
      }
    };

    var closeLightbox = function () {
      lightbox.hidden = true;
      lightboxImg.removeAttribute('src');
      document.body.style.overflow = '';
    };

    document.addEventListener('click', function (event) {
      var target = event.target;
      if (!(target instanceof HTMLImageElement)) {
        return;
      }
      if (!target.closest('.post-content')) {
        return;
      }
      if (target.closest('a')) {
        return;
      }
      var src = target.currentSrc || target.src;
      if (src) {
        openLightbox(src, target.alt);
      }
    });

    lightbox.addEventListener('click', function (event) {
      if (event.target === lightbox || event.target === lightboxClose) {
        closeLightbox();
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !lightbox.hidden) {
        closeLightbox();
      }
    });
  }
})();
