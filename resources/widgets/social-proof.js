/*
 * Social-proof popups, embedded on makers' own websites:
 *   a single async script tag pointing at https://SITE/sp/KEY.js
 *
 * Self-contained (no dependencies). Renders inside a Shadow DOM with textContent only, so neither the host page's CSS
 * nor any listing text can break out. Live activity arrives over Reverb (Pusher protocol, public channel) when the
 * maker's plan includes it; otherwise the feed is re-polled. __SP_DATA__ is replaced server-side with JSON whose
 * <, >, &, ' and " are hex-escaped.
 */
(function () {
  "use strict";
  var D = __SP_DATA__;
  var S = D.settings;
  var script = document.currentScript;
  var opts = (script && script.dataset) || {};
  var preview = opts.preview === "1";
  var KEY = D.key;
  var ns = "sp:" + KEY + ":";

  function store(kind) {
    try { return kind === "local" ? window.localStorage : window.sessionStorage; } catch (e) { return null; }
  }
  var ss = store("session");
  function sget(k) { try { return ss ? ss.getItem(ns + k) : null; } catch (e) { return null; } }
  function sset(k, v) { try { if (ss) ss.setItem(ns + k, String(v)); } catch (e) {} }

  // ---- Targeting: domain lock, page rules, mobile, dismissed --------------------------------------------------
  if (!preview) {
    var host = location.hostname.replace(/^www\./, "").toLowerCase();
    if (S.allowed_domains.length) {
      var okDomain = false;
      for (var i = 0; i < S.allowed_domains.length; i++) {
        var d = S.allowed_domains[i];
        if (host === d || host.slice(-(d.length + 1)) === "." + d) { okDomain = true; break; }
      }
      if (!okDomain) return;
    }
    var path = location.pathname || "/";
    var glob = function (pattern) {
      var re = "^" + pattern.replace(/[.+?^${}()|[\]\\]/g, "\\$&").replace(/\*/g, ".*") + "$";
      try { return new RegExp(re).test(path); } catch (e) { return false; }
    };
    var any = function (list) { for (var j = 0; j < list.length; j++) if (glob(list[j])) return true; return false; };
    if (S.include_paths.length && !any(S.include_paths)) return;
    if (S.exclude_paths.length && any(S.exclude_paths)) return;
    if (!S.show_on_mobile && window.matchMedia && window.matchMedia("(max-width: 640px)").matches) return;
    if (S.allow_dismiss && sget("dismissed") === "1") return;
  }

  // ---- Tracking (views drive the live visitor count; impressions/clicks the analytics) ------------------------
  function track(t) {
    if (preview) return;
    var body = JSON.stringify({ t: t });
    try {
      if (navigator.sendBeacon) { navigator.sendBeacon(D.endpoints.track, new Blob([body], { type: "text/plain" })); return; }
    } catch (e) {}
    try { fetch(D.endpoints.track, { method: "POST", body: body, mode: "no-cors", keepalive: true, credentials: "omit" }); } catch (e) {}
  }
  if (!preview && sget("viewed:" + location.pathname) !== "1") { sset("viewed:" + location.pathname, "1"); track("view"); }

  // ---- Rendering ----------------------------------------------------------------------------------------------
  var dark = S.theme === "dark" || (S.theme === "auto" && window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches);
  var c = dark
    ? { bg: "#18181b", fg: "#fafafa", mute: "#a1a1aa", line: "#3f3f46" }
    : { bg: "#ffffff", fg: "#18181b", mute: "#6b665f", line: "#e8e6e1" };
  var accent = /^#[0-9a-fA-F]{6}$/.test(S.accent) ? S.accent : "#F15A29";
  var pos = S.position.split("-");

  var mount = document.createElement("div");
  mount.setAttribute("data-social-proof", "");
  var root = mount.attachShadow ? mount.attachShadow({ mode: "open" }) : mount;
  var style = document.createElement("style");
  style.textContent =
    ":host{all:initial}" +
    ".wrap{position:fixed;z-index:2147483000;" + pos[0] + ":20px;" + pos[1] + ":20px;max-width:calc(100vw - 40px)}" +
    (preview ? ".wrap{position:absolute}" : "") +
    ".n{font:13px/1.4 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:" + c.fg + ";background:" + c.bg + ";border:1px solid " + c.line + ";border-radius:14px;box-shadow:0 10px 30px rgba(0,0,0,.12),0 2px 6px rgba(0,0,0,.06);display:flex;gap:12px;align-items:center;padding:12px 34px 12px 12px;width:340px;max-width:100%;box-sizing:border-box;cursor:pointer;position:relative;opacity:0;transform:translateY(" + (pos[0] === "top" ? "-" : "") + "12px);transition:opacity .35s ease,transform .35s ease;text-decoration:none}" +
    ".n.in{opacity:1;transform:none}" +
    ".ic{width:42px;height:42px;border-radius:10px;flex:none;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;color:#fff;background:" + accent + ";overflow:hidden}" +
    ".ic img{width:100%;height:100%;object-fit:cover;background:#fff}" +
    ".t{font-weight:600}.s{color:" + c.mute + ";font-size:12px;margin-top:2px;display:flex;gap:6px;align-items:center;flex-wrap:wrap}" +
    ".st{color:#f59e0b;letter-spacing:1px}.v{color:" + accent + ";font-weight:600}" +
    ".x{position:absolute;top:6px;right:8px;border:0;background:none;color:" + c.mute + ";font-size:16px;line-height:1;cursor:pointer;padding:4px}" +
    ".live{width:8px;height:8px;border-radius:50%;background:#10b981;display:inline-block;box-shadow:0 0 0 3px rgba(16,185,129,.2)}" +
    "@media (prefers-reduced-motion: reduce){.n{transition:none;transform:none}}";
  root.appendChild(style);
  var wrap = document.createElement("div");
  wrap.className = "wrap";
  wrap.setAttribute("role", "status");
  wrap.setAttribute("aria-live", "polite");
  root.appendChild(wrap);

  var target = preview && opts.target ? document.querySelector(opts.target) : null;
  function attach() { (target || document.body).appendChild(mount); }
  if (document.body) attach(); else document.addEventListener("DOMContentLoaded", attach);

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = String(text);
    return e;
  }
  function stars(n) { var s = "", r = Math.round(n); for (var i = 0; i < 5; i++) s += i < r ? "\u2605" : "\u2606"; return s; }
  function ago(iso) {
    var t = Date.parse(iso); if (!t) return "";
    var s = Math.max(1, Math.round((Date.now() - t) / 1000));
    if (s < 60) return "just now";
    var m = Math.round(s / 60); if (m < 60) return m + (m === 1 ? " minute ago" : " minutes ago");
    var h = Math.round(m / 60); if (h < 24) return h + (h === 1 ? " hour ago" : " hours ago");
    var d = Math.round(h / 24); return d + (d === 1 ? " day ago" : " days ago");
  }
  var P = D.product;

  // One popup = { icon, title, sub (array of nodes/strings), href }
  function fromEvent(e) {
    if (e.type === "upvote") return { icon: "logo", title: "Someone upvoted " + P.name, sub: [ago(e.at), "on " + D.site], href: P.url };
    if (e.type === "bookmark") return { icon: "logo", title: "Someone saved " + P.name, sub: [ago(e.at), "on " + D.site], href: P.url };
    if (e.type === "review") {
      var st = el("span", "st", stars(e.rating || 5));
      return { icon: "logo", title: (e.actor || "A user") + " reviewed " + P.name, sub: [st, e.text ? "\u201C" + e.text + "\u201D" : ago(e.at)], href: P.url };
    }
    return null;
  }
  function statsCards() {
    var out = [], st = D.stats, src = S.sources;
    if (src.live_visitors && st.live_visitors > 1) {
      out.push({ icon: "\uD83D\uDC40", title: st.live_visitors + " people are viewing this site", sub: [el("span", "live"), "right now"], href: null });
    }
    if (src.activity_stats && st.votes_week > 0) {
      out.push({ icon: "\uD83D\uDD25", title: st.votes_week + (st.votes_week === 1 ? " person" : " people") + " upvoted " + P.name + " this week", sub: [el("span", "v", "\u25B2 " + st.votes_total.toLocaleString() + " total"), "on " + D.site], href: P.url });
    }
    if (src.rating_summary && st.rating !== null && st.reviews_count > 0) {
      out.push({ icon: "\u2B50", title: "Rated " + st.rating.toFixed(1) + "/5 by " + st.reviews_count + (st.reviews_count === 1 ? " reviewer" : " reviewers"), sub: [el("span", "st", stars(st.rating)), "on " + D.site], href: P.url });
    }
    if (src.uptime_status && st.uptime === "up") {
      out.push({ icon: "\u2705", title: "All systems operational", sub: [el("span", "live"), "Monitored by " + D.site], href: P.url });
    }
    for (var i = 0; i < S.messages.length; i++) {
      var m = S.messages[i];
      out.push({ icon: "\uD83D\uDCE3", title: m.text, sub: [P.name], href: m.url, own: true });
    }
    return out;
  }

  var queue = [];
  function rebuild() {
    queue = [];
    var ev = D.events.map(fromEvent).filter(Boolean), st = statsCards();
    // Interleave activity with stats/announcements so neither crowds out the other.
    var n = Math.max(ev.length, st.length);
    for (var i = 0; i < n; i++) { if (ev[i]) queue.push(ev[i]); if (st[i]) queue.push(st[i]); }
    if (preview && !queue.length) {
      queue.push({ icon: "logo", title: "Someone upvoted " + P.name, sub: ["just now", "(sample: real activity shows here)"], href: null });
    }
  }
  rebuild();

  var shown = parseInt(sget("shown") || "0", 10) || 0;
  var idx = 0, current = null, timer = null, stopped = false, started = false;
  var T = S.timing;

  function render(card) {
    var n = el(card.href ? "a" : "div", "n");
    if (card.href) { n.href = card.href; n.target = "_blank"; n.rel = "noopener"; }
    var ic = el("div", "ic");
    if (card.icon === "logo") {
      if (P.logo) { var img = el("img"); img.src = P.logo; img.alt = ""; ic.appendChild(img); }
      else ic.textContent = (P.name || "?").charAt(0).toUpperCase();
    } else { ic.textContent = card.icon; ic.style.background = "transparent"; ic.style.fontSize = "26px"; }
    n.appendChild(ic);
    var body = el("div");
    body.appendChild(el("div", "t", card.title));
    var sub = el("div", "s");
    for (var i = 0; i < card.sub.length; i++) {
      var part = card.sub[i];
      if (part === "" || part == null) continue;
      sub.appendChild(typeof part === "string" ? el("span", null, part) : part);
    }
    if (D.branded && !card.own) {
      var by = el("span", null, "\u00B7 verified by " + D.site);
      sub.appendChild(by);
    }
    body.appendChild(sub);
    n.appendChild(body);
    n.addEventListener("click", function () { if (S.analytics) track("click"); });
    if (S.allow_dismiss) {
      var x = el("button", "x", "\u00D7");
      x.type = "button";
      x.setAttribute("aria-label", "Close notifications");
      x.addEventListener("click", function (e) {
        e.preventDefault(); e.stopPropagation();
        if (!preview) sset("dismissed", "1");
        stopped = true; hide();
      });
      n.appendChild(x);
    }
    return n;
  }

  function hide() {
    if (!current) return;
    var old = current; current = null;
    old.classList.remove("in");
    setTimeout(function () { if (old.parentNode) old.parentNode.removeChild(old); }, 400);
  }

  var socket = null;
  function next() {
    // A preview whose container was removed (dashboard re-render) shuts itself down.
    if (preview && started && !mount.isConnected) { stopped = true; if (socket) socket.close(); }
    if (stopped || !queue.length) return;
    started = true;
    if (!preview && shown >= T.max_per_visit) return;
    if (idx >= queue.length) { if (!T.loop && !preview) return; idx = 0; }
    var card = queue[idx++];
    hide();
    var n = render(card);
    wrap.appendChild(n);
    current = n;
    requestAnimationFrame(function () { requestAnimationFrame(function () { n.classList.add("in"); }); });
    shown++; sset("shown", shown);
    if (S.analytics) track("impression");
    timer = setTimeout(function () { hide(); timer = setTimeout(next, (preview ? 1.5 : T.gap) * 1000); }, T.display * 1000);
  }

  function showNow(card) {
    // Fresh live activity jumps the queue.
    if (stopped) return;
    queue.splice(idx, 0, card);
    if (!current) { clearTimeout(timer); next(); }
  }

  setTimeout(next, (preview ? 0.5 : T.initial_delay) * 1000);

  // ---- Live updates -------------------------------------------------------------------------------------------
  function onActivity(e) {
    if (!e || !e.type) return;
    for (var i = 0; i < D.events.length; i++) if (D.events[i].id === e.id) return;
    D.events.unshift(e);
    var card = fromEvent(e);
    if (card) showNow(card);
  }

  function connect(rt, attempt) {
    if (!window.WebSocket) return poll();
    var url = (rt.scheme === "https" ? "wss" : "ws") + "://" + rt.host + ":" + rt.port + "/app/" + encodeURIComponent(rt.key) + "?protocol=7&client=js&version=8.4.0&flash=false";
    var ws, pinger;
    try { ws = new WebSocket(url); } catch (e) { return poll(); }
    socket = ws;
    ws.onmessage = function (m) {
      var msg; try { msg = JSON.parse(m.data); } catch (e) { return; }
      if (msg.event === "pusher:connection_established") {
        attempt = 0;
        ws.send(JSON.stringify({ event: "pusher:subscribe", data: { channel: "social-proof." + KEY } }));
        pinger = setInterval(function () { try { ws.send('{"event":"pusher:ping","data":{}}'); } catch (e) {} }, 30000);
      } else if (msg.event === "pusher:ping") {
        ws.send('{"event":"pusher:pong","data":{}}');
      } else if (msg.event === "activity") {
        var data = msg.data; if (typeof data === "string") { try { data = JSON.parse(data); } catch (e) { data = null; } }
        onActivity(data);
      }
    };
    ws.onclose = function () {
      clearInterval(pinger);
      if (stopped) return;
      if (attempt >= 6) return poll();
      setTimeout(function () { connect(rt, attempt + 1); }, Math.min(60000, 2000 * Math.pow(2, attempt)));
    };
  }

  function poll() {
    setInterval(function () {
      if (document.hidden) return;
      fetch(D.endpoints.feed, { credentials: "omit" }).then(function (r) { return r.ok ? r.json() : null; }).then(function (fresh) {
        if (!fresh) return;
        D.stats = fresh.stats;
        var evs = fresh.events || [];
        for (var i = evs.length - 1; i >= 0; i--) onActivity(evs[i]);
      }).catch(function () {});
    }, 60000);
  }

  if (D.realtime) connect(D.realtime, 0); else if (!preview) poll();
})();
