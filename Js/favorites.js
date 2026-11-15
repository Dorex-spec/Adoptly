/**
 * Adoptly Favorites System
 *
 * Favorites are stored in localStorage under "adoptly:favorites" as pet snapshots.
 * Shared between Browse_page.html, heart.html, Pet_details.php, etc.
 */
(function () {
  'use strict';
  if (window.AdoptlyFavorites) return;

  var KEY = 'adoptly:favorites';
  var CHANGE_EVENT = 'adoptly:favorites-changed';
  var FIELDS = ['name', 'type', 'img', 'location', 'breed', 'age', 'gender', 'size', 'color', 'status'];

  // Used only if the browser blocks localStorage (e.g. some private modes).
  var memoryList = null;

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

  function read() {
    if (memoryList) return memoryList.slice();
    try {
      var list = JSON.parse(window.localStorage.getItem(KEY) || '[]');
      return Array.isArray(list) ? list.filter(function (p) { return p && keyOf(p.name); }) : [];
    } catch (error) {
      return [];
    }
  }

  function publicActionsUrl() {
    var path = window.location.pathname || '';
    if (path.indexOf('/Html/') !== -1 || path.indexOf('/php/') !== -1 || path.indexOf('/admin/') !== -1) {
      return '../php/public_actions.php';
    }
    return 'php/public_actions.php';
  }

  function syncServer(action, payload) {
    if (typeof fetch !== 'function') return;
    try {
      fetch(publicActionsUrl(), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign({ action: action }, payload || {}))
      }).catch(function () {});
    } catch (e) {}
  }

  function write(list, skipServerSync) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify(list));
      memoryList = null;
    } catch (error) {
      memoryList = list.slice();
      console.warn('Adoptly: favorites could not be saved in this browser and will reset when you leave the page.', error);
    }
    if (!skipServerSync) {
      syncServer('sync_favorites', {
        favorites: list.map(function (p) { return p && p.name ? p.name : ''; }).filter(Boolean)
      });
    }
    document.dispatchEvent(new CustomEvent(CHANGE_EVENT, { detail: { favorites: list.slice() } }));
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
      if (!keyOf(entry.name)) return;
      var list = read().filter(function (p) { return keyOf(p.name) !== keyOf(entry.name); });
      entry.savedAt = Date.now();
      list.push(entry);
      write(list);
    },

    remove: function (name) {
      var key = keyOf(name);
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
      var latest = {};
      latestPets.forEach(function (p) { if (p && keyOf(p.name)) latest[keyOf(p.name)] = p; });
      var changed = false;
      var list = read().map(function (saved) {
        var fresh = latest[keyOf(saved.name)];
        if (!fresh) return saved;
        var merged = cleanPet(fresh);
        merged.savedAt = saved.savedAt;
        if (JSON.stringify(merged) !== JSON.stringify(saved)) changed = true;
        return merged;
      });
      if (changed) write(list);
    },

    /** Calls callback(favorites) whenever favorites change on this page or in another tab. */
    onChange: function (callback) {
      document.addEventListener(CHANGE_EVENT, function () { callback(read()); });
      window.addEventListener('storage', function (event) {
        if (event.key === KEY || event.key === null) callback(read());
      });
      // Pages restored with the Back button are not reloaded, so re-check them.
      window.addEventListener('pageshow', function (event) {
        if (event.persisted) callback(read());
      });
    }
  };

  window.AdoptlyFavorites = api;
})();
