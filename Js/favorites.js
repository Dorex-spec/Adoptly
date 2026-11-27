/**
 * Adoptly Favorites System
 *
 * Favorites are stored in localStorage under "adoptly:favorites" as pet snapshots.
 * Shared between Browse_page.html, heart.html, Pet_details.php, etc.
 */
(function () {
  'use strict';
  if (window.AdoptlyFavorites) return;

  var SCRIPT_SRC = (document.currentScript && document.currentScript.src) ? document.currentScript.src : '';
  var KEY = 'adoptly:favorites';
  var GUEST_KEY = 'adoptly:favorites:guest';
  var OWNER_KEY = 'adoptly:favorites:owner';
  var CHANGE_EVENT = 'adoptly:favorites-changed';
  var FIELDS = ['name', 'type', 'img', 'location', 'breed', 'age', 'gender', 'size', 'color', 'status'];

  // Used only if the browser blocks localStorage (e.g. some private modes).
  var memoryList = null;
  var sessionState = { known: false, loggedIn: false, userHash: '' };
  var catalogCache = null;
  var syncPromise = null;
  var pendingOps = [];
  var mutationCounter = 0;

  function keyOf(name) {
    return String(name == null ? '' : name).trim().toLowerCase();
  }

  function cleanPet(pet) {
    var clean = {};
    FIELDS.forEach(function (field) {
      var value = pet && pet[field];
      clean[field] = value == null ? '' : String(value).trim();
    });
    var goodWith = pet && pet.goodWith;
    if (typeof goodWith === 'string') goodWith = goodWith.split(/[,|]/);
    clean.goodWith = Array.isArray(goodWith)
      ? goodWith.map(function (v) { return String(v).trim().toLowerCase(); }).filter(Boolean)
      : [];
    return clean;
  }

  function readKey(storageKey) {
    try {
      var list = JSON.parse(window.localStorage.getItem(storageKey) || '[]');
      return Array.isArray(list) ? list.filter(function (p) { return p && keyOf(p.name); }) : [];
    } catch (error) {
      return [];
    }
  }

  function read() {
    if (memoryList) return memoryList.slice();
    return readKey(KEY);
  }

  function phpBasePath() {
    if (SCRIPT_SRC) {
      try {
        return new URL('../php/', SCRIPT_SRC).href;
      } catch (e) {}
    }
    var path = (window.location.pathname || '').toLowerCase();
    if (path.indexOf('/html/') !== -1 || path.indexOf('/php/') !== -1 || path.indexOf('/admin/') !== -1) {
      return '../php/';
    }
    return 'php/';
  }

  function applyPendingOps(baseList, ops) {
    var result = (baseList || []).slice();
    (ops || []).forEach(function (op) {
      if (!op || !op.key) return;
      if (op.op === 'remove') {
        result = result.filter(function (p) { return keyOf(p && p.name) !== op.key; });
      } else if (op.op === 'add' && op.pet) {
        result = result.filter(function (p) { return keyOf(p && p.name) !== op.key; });
        result.push(op.pet);
      }
    });
    return result;
  }

  function syncServer(action, payload) {
    if (typeof fetch !== 'function') return Promise.resolve(null);
    try {
      return fetch(phpBasePath() + 'public_actions.php', {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign({ action: action }, payload || {}))
      }).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; });
    } catch (e) {
      return Promise.resolve(null);
    }
  }

  function hydrateSnapshots(names, existingPools) {
    var byKey = {};
    (existingPools || []).forEach(function (pool) {
      (pool || []).forEach(function (item) {
        var k = keyOf(item && item.name);
        if (k && (!byKey[k] || (!byKey[k].img && item.img))) {
          byKey[k] = item;
        }
      });
    });
    var missing = false;
    var hydrated = names.map(function (rawName) {
      var k = keyOf(rawName);
      var match = byKey[k];
      if (match) {
        var c = cleanPet(match);
        c.savedAt = match.savedAt || Date.now();
        return c;
      }
      missing = true;
      return cleanPet({ name: rawName, savedAt: Date.now() });
    });

    if (missing && typeof fetch === 'function') {
      var catalogPromise = catalogCache
        ? Promise.resolve(catalogCache)
        : fetch(phpBasePath() + 'Browse_page.php?action=get_pets', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { catalogCache = (d && Array.isArray(d.pets)) ? d.pets : null; return catalogCache; })
            .catch(function () { return null; });

      catalogPromise.then(function (pets) {
        if (Array.isArray(pets)) api.refresh(pets);
      });
    }
    return hydrated;
  }

  function write(list, skipServerSync) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify(list));
      memoryList = null;
      if (!skipServerSync) {
        var owner = window.localStorage.getItem(OWNER_KEY) || '';
        if (!sessionState.loggedIn && !owner) {
          window.localStorage.setItem(GUEST_KEY, JSON.stringify(list));
        }
      }
    } catch (error) {
      memoryList = list.slice();
      console.warn('Adoptly: favorites could not be saved in this browser and will reset when you leave the page.', error);
    }
    if (!skipServerSync && sessionState.known && sessionState.loggedIn) {
      syncServer('sync_favorites', {
        mode: 'replace',
        favorites: list.map(function (p) { return p && p.name ? p.name : ''; }).filter(Boolean)
      });
    }
    document.dispatchEvent(new CustomEvent(CHANGE_EVENT, { detail: { favorites: list.slice() } }));
  }

  function syncWithAccount() {
    if (typeof fetch !== 'function') return Promise.resolve([]);
    if (syncPromise) return syncPromise;

    var startMutation = mutationCounter;
    syncPromise = fetch(phpBasePath() + 'public_actions.php?action=get_favorites&_=' + Date.now(), {
      credentials: 'same-origin',
      cache: 'no-store'
    })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (data) {
        if (!data || !data.ok) return read();
        sessionState.known = true;
        sessionState.loggedIn = Boolean(data.loggedIn);
        sessionState.userHash = data.userHash || '';

        var prevOwner = '';
        var guestList = [];
        try {
          prevOwner = window.localStorage.getItem(OWNER_KEY) || '';
          guestList = readKey(GUEST_KEY);
        } catch (e) {}

        var queuedOps = pendingOps.splice(0, pendingOps.length);
        var hadConcurrentOps = queuedOps.length > 0 || mutationCounter !== startMutation;

        if (sessionState.loggedIn && sessionState.userHash) {
          if (guestList.length > 0) {
            return syncServer('claim_guest_favorites', {
              favorites: guestList.map(function (p) { return p.name; })
            }).then(function (claimed) {
              var serverNames = (claimed && Array.isArray(claimed.favorites)) ? claimed.favorites : (data.favorites || []);
              try {
                window.localStorage.removeItem(GUEST_KEY);
                window.localStorage.setItem(OWNER_KEY, sessionState.userHash);
              } catch (e) {}
              var merged = hydrateSnapshots(serverNames, [guestList, prevOwner === sessionState.userHash ? read() : []]);
              var extraOps = queuedOps.concat(pendingOps.splice(0, pendingOps.length));
              if (extraOps.length > 0) {
                merged = applyPendingOps(merged, extraOps);
                write(merged, true);
                syncServer('sync_favorites', {
                  mode: 'replace',
                  favorites: merged.map(function (p) { return p && p.name ? p.name : ''; }).filter(Boolean)
                });
                return merged;
              }
              write(merged, true);
              return merged;
            });
          }

          var serverNames = Array.isArray(data.favorites) ? data.favorites : [];
          var currentList = read();
          try { window.localStorage.setItem(OWNER_KEY, sessionState.userHash); } catch (e) {}

          if (queuedOps.length > 0) {
            var baseHydrated = hydrateSnapshots(serverNames, [prevOwner === sessionState.userHash ? currentList : [], currentList]);
            var reconciled = applyPendingOps(baseHydrated, queuedOps);
            write(reconciled, true);
            syncServer('sync_favorites', {
              mode: 'replace',
              favorites: reconciled.map(function (p) { return p && p.name ? p.name : ''; }).filter(Boolean)
            });
            return reconciled;
          }

          if (hadConcurrentOps) {
            syncServer('sync_favorites', {
              mode: 'replace',
              favorites: currentList.map(function (p) { return p && p.name ? p.name : ''; }).filter(Boolean)
            });
            return currentList;
          }

          var serverKeys = serverNames.map(keyOf).join('|');
          var localKeys = currentList.map(function (p) { return keyOf(p.name); }).join('|');
          if (prevOwner !== sessionState.userHash || serverKeys !== localKeys) {
            var synced = hydrateSnapshots(serverNames, [prevOwner === sessionState.userHash ? currentList : []]);
            write(synced, true);
            return synced;
          }
          return currentList;
        } else {
          // User logged out of an authenticated account: clear cached account hearts cleanly.
          if (prevOwner !== '') {
            try {
              window.localStorage.removeItem(OWNER_KEY);
              window.localStorage.removeItem(GUEST_KEY);
            } catch (e) {}
            var guestAfterLogout = queuedOps.length > 0 ? applyPendingOps([], queuedOps) : [];
            write(guestAfterLogout, true);
            if (guestAfterLogout.length > 0) {
              try { window.localStorage.setItem(GUEST_KEY, JSON.stringify(guestAfterLogout)); } catch (e) {}
            }
            return guestAfterLogout;
          }
          return read();
        }
      })
      .catch(function () { return read(); })
      .then(function (result) {
        syncPromise = null;
        return result;
      }, function () {
        syncPromise = null;
        return read();
      });

    return syncPromise;
  }

  var api = {
    KEY: KEY,

    /** All favorites, oldest saved first. Each item has the pet fields plus savedAt (ms). */
    getAll: function () {
      return read();
    },

    has: function (name) {
      var key = keyOf(name);
      return read().some(function (p) { return keyOf(p.name) === key; });
    },

    add: function (pet) {
      var entry = cleanPet(pet);
      var key = keyOf(entry.name);
      if (!key) return;
      mutationCounter++;
      entry.savedAt = Date.now();
      if (syncPromise || !sessionState.known) {
        pendingOps.push({ op: 'add', key: key, pet: entry });
      }
      var list = read().filter(function (p) { return keyOf(p.name) !== key; });
      list.push(entry);
      write(list);
    },

    remove: function (name) {
      var key = keyOf(name);
      if (!key) return;
      mutationCounter++;
      if (syncPromise || !sessionState.known) {
        pendingOps.push({ op: 'remove', key: key, name: name });
      }
      write(read().filter(function (p) { return keyOf(p.name) !== key; }));
    },

    /** Adds the pet if it isn't a favorite yet, removes it otherwise. Returns the new state. */
    toggle: function (pet) {
      if (api.has(pet && pet.name)) {
        api.remove(pet.name);
        return false;
      }
      api.add(pet);
      return true;
    },

    /** Refreshes saved snapshots with the latest listing data, keeping the saved order. */
    refresh: function (latestPets) {
      if (!Array.isArray(latestPets)) return;
      catalogCache = latestPets;
      var latest = {};
      latestPets.forEach(function (p) { if (p && keyOf(p.name)) latest[keyOf(p.name)] = p; });
      var changed = false;
      var list = read().map(function (saved) {
        var fresh = latest[keyOf(saved.name)];
        if (!fresh) return saved;
        var merged = cleanPet(fresh);
        merged.savedAt = saved.savedAt || Date.now();
        if (JSON.stringify(merged) !== JSON.stringify(saved)) changed = true;
        return merged;
      });
      if (changed) write(list, true);
    },

    syncWithAccount: syncWithAccount,

    /** Calls callback(favorites) whenever favorites change on this page or in another tab. */
    onChange: function (callback) {
      document.addEventListener(CHANGE_EVENT, function () { callback(read()); });
      window.addEventListener('storage', function (event) {
        if (event.key === KEY || event.key === null) callback(read());
      });
      // Pages restored with the Back button are not reloaded, so re-check them.
      window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
          syncWithAccount();
          callback(read());
        }
      });
    }
  };

  window.AdoptlyFavorites = api;
  syncWithAccount();
})();
