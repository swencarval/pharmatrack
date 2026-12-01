"use strict";

const CACHE_VERSION = "pharmatrack-v1";
const APP_SHELL_CACHE = CACHE_VERSION + "-app";
const STATIC_CACHE = CACHE_VERSION + "-static";
const OFFLINE_URL = "./offline.html";

const APP_SHELL = [
  "./",
  "./home.html",
  "./login.html",
  "./account.html",
  "./order.html",
  "./wishlist.html",
  "./map.html",
  "./chatbot.html",
  OFFLINE_URL,
  "./pwa-icons/icon-192.png",
  "./pwa-icons/icon-512.png"
];

self.addEventListener("install", function (event) {
  event.waitUntil(
    caches.open(APP_SHELL_CACHE).then(function (cache) {
      return cache.addAll(APP_SHELL);
    }).then(function () {
      return self.skipWaiting();
    })
  );
});

self.addEventListener("activate", function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (key) {
        return key.indexOf("pharmatrack-v") === 0 &&
          key !== APP_SHELL_CACHE &&
          key !== STATIC_CACHE;
      }).map(function (key) {
        return caches.delete(key);
      }));
    }).then(function () {
      return self.clients.claim();
    })
  );
});

self.addEventListener("fetch", function (event) {
  const request = event.request;
  if (request.method !== "GET") return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (url.pathname.includes("/api/") ||
      url.pathname.endsWith("/medicines.php") ||
      url.pathname.endsWith("/pharmacies.php")) {
    return;
  }

  if (request.mode === "navigate") {
    event.respondWith(
      fetch(request).then(function (response) {
        if (response && response.ok) {
          const copy = response.clone();
          caches.open(APP_SHELL_CACHE).then(function (cache) {
            cache.put(request, copy);
          });
        }
        return response;
      }).catch(function () {
        return caches.match(request).then(function (cached) {
          return cached || caches.match(OFFLINE_URL);
        });
      })
    );
    return;
  }

  event.respondWith(
    caches.match(request).then(function (cached) {
      if (cached) return cached;
      return fetch(request).then(function (response) {
        if (response && response.ok) {
          const copy = response.clone();
          caches.open(STATIC_CACHE).then(function (cache) {
            cache.put(request, copy);
          });
        }
        return response;
      });
    })
  );
});
