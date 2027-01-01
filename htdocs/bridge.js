// Pengganti PyWebView/WebSocket: request() lewat fetch, event lewat polling.
(() => {
  const root = new URL(".", document.currentScript.src).href;
  const isAdmin = () => window.AUCTION_AREA === "admin" || /\/admin(\/|$)/.test(location.pathname);
  let cursor = 0, events = [], timer = null, online = {}, active = false,
    csrf = sessionStorage.getItem(isAdmin() ? "auction_admin_csrf" : "auction_user_csrf") || "";
  async function request(action, data = {}) {
    const headers = {"Content-Type": "application/json", "X-App": "1"};
    if (csrf) headers["X-CSRF-Token"] = csrf;
    const res = await fetch(root + "api.php" + (isAdmin() ? "?area=admin" : ""), {method: "POST", headers, body: JSON.stringify({action, data})});
    let r;
    try { r = await res.json(); sessionStorage.removeItem("reloaded"); }
    catch (e) { // cookie keamanan hosting kedaluwarsa: muat ulang sekali
      if (!sessionStorage.getItem("reloaded")) { sessionStorage.setItem("reloaded", "1"); location.reload(); }
      return {status: "ERROR", message: "Server tidak mengirim respons yang valid."};
    }
    if (action === "GET_CSRF" && r.status === "SUCCESS") {
      csrf = r.data.csrf || "";
      sessionStorage.setItem(isAdmin() ? "auction_admin_csrf" : "auction_user_csrf", csrf);
    }
    if (action === "LOGIN" && r.status === "SUCCESS") {
      csrf = r.data.csrf || "";
      sessionStorage.setItem(isAdmin() ? "auction_admin_csrf" : "auction_user_csrf", csrf);
      cursor = r.data.cursor; online = {}; active = true; schedule(2000);
    }
    if (r.code === "NO_SESSION" && active) { stop(); events.push({type: "EVENT", event: "DISCONNECTED", data: {}}); }
    if (action === "SHARE_ROOM" && r.data.token) { r.data.url = root + "room/" + r.data.token; r.data.qr_b64 = await qr(r.data.url); }
    return r;
  }
  function qr(text) {
    if (!window.QRCode) return Promise.resolve("");
    const el = document.createElement("div"); new QRCode(el, {text, width: 220, height: 220});
    return Promise.resolve(el.querySelector("canvas").toDataURL().split(",")[1]);
  }
  function stop() { active = false; clearTimeout(timer); }
  function schedule(ms) { clearTimeout(timer); timer = setTimeout(poll, ms); }
  async function poll() {
    if (!active) return;
    if (document.hidden) return schedule(3000);
    let next = 5000;
    try {
      const r = await request("POLL", {since: cursor});
      if (r.status === "SUCCESS") {
        cursor = r.data.cursor; events.push(...r.data.events);
        for (const p of r.data.presence) {
          const k = p.room_id + "|" + p.username, on = !!Number(p.online);
          if (online[k] !== on) events.push({type: "EVENT", event: "PARTICIPANT_PRESENCE", data: {room_id: p.room_id, username: p.username, online: on}});
          online[k] = on;
        }
        next = r.data.running ? 2500 : 8000;
      }
    } catch (e) { next = 8000; }
    if (active) schedule(next);
  }
  window.pywebview = {api: {request, connect: async () => ({status: "SUCCESS"}), poll: async () => events.splice(0),
    close: async () => { stop(); await request("LOGOUT"); }}};
})();
