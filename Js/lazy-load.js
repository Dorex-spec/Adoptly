/**
 * Adoptly Unified Lazy Loading & Route Transition Engine
 * Provides:
 * 1. Native image/media lazy loading (loading="lazy", decoding="async").
 * 2. Visual skeleton/blur-up placeholder and smooth fade-in for all images.
 * 3. MutationObserver to handle dynamically inserted cards/images.
 * 4. IntersectionObserver for elements with [data-bg] or [data-lazy-bg].
 * 5. Universal top progress bar for smooth navigation transition across pages.
 */
(function() {
  'use strict';
  if (window.AdoptlyLazy) return;

  // 1. Inject Styles
  if (!document.getElementById('adoptly-lazy-styles')) {
    const style = document.createElement('style');
    style.id = 'adoptly-lazy-styles';
    style.textContent = `
      /* Top Page Navigation Progress Bar */
      #adoptly-page-progress {
        position: fixed;
        top: 0;
        left: 0;
        width: 0%;
        height: 3px;
        background: linear-gradient(90deg, #E05A4F, #FF8A7A, #E05A4F);
        background-size: 200% 100%;
        box-shadow: 0 1px 8px rgba(224, 90, 79, 0.6);
        z-index: 9999999;
        pointer-events: none;
        transition: width 0.3s cubic-bezier(0.1, 0.85, 0.25, 1), opacity 0.35s ease;
        opacity: 0;
      }
      #adoptly-page-progress.active {
        opacity: 1;
      }
      #adoptly-page-progress.done {
        width: 100% !important;
        opacity: 0;
      }

      /* Lazy Image Smooth Fade-In and Shimmer Effect */
      img[loading="lazy"], .lazy-img {
        transition: opacity 0.35s ease-in-out, filter 0.35s ease-in-out;
      }
      img[loading="lazy"]:not(.lazy-loaded):not([data-no-lazy]):not([src=""]):not([src^="data:"]) {
        opacity: 0.65;
        filter: blur(3px);
      }
      img[loading="lazy"].lazy-loaded, .lazy-img.lazy-loaded {
        opacity: 1 !important;
        filter: blur(0) !important;
      }

      /* Skeleton placeholder animation for card loading */
      @keyframes adoptlyLazyShimmer {
        0% { background-position: -200% 0; }
        100% { background-position: 200% 0; }
      }
      .lazy-skeleton {
        background: linear-gradient(90deg, #f0edea 25%, #fdf8f6 50%, #f0edea 75%) !important;
        background-size: 200% 100% !important;
        animation: adoptlyLazyShimmer 1.4s infinite !important;
      }
    `;
    (document.head || document.documentElement).appendChild(style);
  }

  // 2. Setup Top Progress Bar
  let progressBar = null;
  function getProgressBar() {
    if (!progressBar) {
      progressBar = document.getElementById('adoptly-page-progress');
      if (!progressBar) {
        progressBar = document.createElement('div');
        progressBar.id = 'adoptly-page-progress';
        progressBar.setAttribute('aria-hidden', 'true');
        if (document.body) {
          document.body.appendChild(progressBar);
        } else if (document.documentElement) {
          document.documentElement.appendChild(progressBar);
        }
      }
    }
    return progressBar;
  }

  let progressTimer = null;
  function startProgress() {
    const bar = getProgressBar();
    if (!bar) return;
    clearTimeout(progressTimer);
    bar.classList.remove('done');
    bar.classList.add('active');
    bar.style.width = '25%';
    progressTimer = setTimeout(() => {
      bar.style.width = '65%';
      progressTimer = setTimeout(() => {
        bar.style.width = '85%';
      }, 350);
    }, 150);
  }

  function completeProgress() {
    const bar = getProgressBar();
    if (!bar) return;
    clearTimeout(progressTimer);
    bar.style.width = '100%';
    progressTimer = setTimeout(() => {
      bar.classList.add('done');
      bar.classList.remove('active');
      setTimeout(() => {
        bar.style.width = '0%';
        bar.classList.remove('done');
      }, 400);
    }, 200);
  }

  // Start progress on initial load
  startProgress();
  if (document.readyState === 'complete') {
    completeProgress();
  } else {
    window.addEventListener('load', completeProgress, { once: true });
    document.addEventListener('DOMContentLoaded', () => {
      const bar = getProgressBar();
      if (bar) bar.style.width = '80%';
    }, { once: true });
  }

  // Reset progress bar when page is restored from bfcache
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
      const bar = getProgressBar();
      if (bar) {
        clearTimeout(progressTimer);
        bar.classList.remove('active', 'done');
        bar.style.width = '0%';
      }
    }
  });

  // Intercept internal link clicks to trigger progress bar
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || !(e.target instanceof Element)) return;
    const link = e.target.closest('a');
    if (!link || !link.href) return;
    if (link.target && link.target !== '_self') return;
    if (link.hasAttribute('download')) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const url = link.href;
    const lowerUrl = url.toLowerCase();
    if (lowerUrl.startsWith('javascript:') || lowerUrl.startsWith('mailto:') || lowerUrl.startsWith('tel:')) {
      return;
    }
    if (url.includes('#')) {
      const hashIndex = url.indexOf('#');
      if (hashIndex !== -1 && url.substring(0, hashIndex) === window.location.href.split('#')[0]) {
        return; // In-page anchor jump
      }
    }
    // Only same-origin navigation
    try {
      const targetUrl = new URL(url, window.location.href);
      if (targetUrl.origin === window.location.origin) {
        startProgress();
      }
    } catch (_) {}
  }, { passive: true });

  // 3. Process an Image for Lazy Loading
  function processImage(img) {
    if (!img || img.nodeType !== 1) return;
    if (!img.hasAttribute('loading')) {
      img.setAttribute('loading', 'lazy');
    }
    if (!img.hasAttribute('decoding')) {
      img.setAttribute('decoding', 'async');
    }

    if (img.complete && (img.naturalWidth > 0 || Boolean(img.getAttribute('src')))) {
      img.classList.add('lazy-loaded');
    } else {
      const markLoaded = () => {
        img.classList.add('lazy-loaded');
        img.removeEventListener('load', markLoaded);
        img.removeEventListener('error', markLoaded);
      };
      img.addEventListener('load', markLoaded);
      img.addEventListener('error', markLoaded);
    }
  }

  // 4. Background Image Lazy Loading Observer
  let bgObserver = null;
  if ('IntersectionObserver' in window) {
    bgObserver = new IntersectionObserver((entries, obs) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          const el = entry.target;
          const bg = el.getAttribute('data-bg') || el.getAttribute('data-lazy-bg');
          if (bg) {
            el.style.backgroundImage = `url("${bg}")`;
            el.classList.add('lazy-loaded');
          }
          obs.unobserve(el);
        }
      });
    }, { rootMargin: '250px 0px' });
  }

  function processBgElement(el) {
    if (bgObserver && (el.hasAttribute('data-bg') || el.hasAttribute('data-lazy-bg'))) {
      bgObserver.observe(el);
    }
  }

  // 5. Scan all existing DOM elements
  function scanDOM(root = document) {
    const imgs = root.querySelectorAll ? root.querySelectorAll('img') : [];
    imgs.forEach(processImage);

    const bgs = root.querySelectorAll ? root.querySelectorAll('[data-bg], [data-lazy-bg]') : [];
    bgs.forEach(processBgElement);
  }

  // Initial Scan
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => scanDOM());
  } else {
    scanDOM();
  }

  // 6. MutationObserver to handle dynamically created images
  if ('MutationObserver' in window) {
    const observer = new MutationObserver((mutations) => {
      for (const m of mutations) {
        if (m.type === 'childList') {
          m.addedNodes.forEach(node => {
            if (node.nodeType === 1) {
              if (node.tagName === 'IMG') {
                processImage(node);
              } else if (node.querySelectorAll) {
                scanDOM(node);
              }
            }
          });
        }
      }
    });

    const observeBody = () => {
      if (document.body) {
        observer.observe(document.body, { childList: true, subtree: true });
      }
    };

    if (document.body) {
      observeBody();
    } else {
      document.addEventListener('DOMContentLoaded', observeBody, { once: true });
    }
  }

  // Expose global API
  window.AdoptlyLazy = {
    scan: scanDOM,
    process: processImage,
    startProgress: startProgress,
    completeProgress: completeProgress
  };
})();
