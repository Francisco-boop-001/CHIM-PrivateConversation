"use strict";

const test = require("node:test");
const assert = require("node:assert/strict");
const app = require("../../chim4/CHIM/Plugins/private-conversation/ingame/app.js");

function makeElement(tag, id) {
  const listeners = new Map();
  const children = [];
  return {
    tagName: tag.toUpperCase(),
    id: id || "",
    value: "",
    checked: false,
    disabled: false,
    hidden: false,
    textContent: "",
    className: "",
    children,
    set innerHTML(val) {
      if (val === "") children.length = 0;
    },
    get innerHTML() {
      return children.map((c) => c.textContent).join("");
    },
    appendChild(child) {
      children.push(child);
      return child;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    async dispatch(type) {
      for (const fn of listeners.get(type) || []) {
        await fn({ target: this });
      }
    }
  };
}

function makeDoc() {
  const ids = [
    "window-nav", "back-button", "close-button", "status-dot", "phase",
    "scene-summary", "refresh-button", "notice", "spectator-banner", "cast-meta",
    "scene-mode", "bystanders", "turn-length", "max-turns-field", "max-turns",
    "include-player", "allow-actions-field", "allow-actions", "cast-count",
    "actor-options", "scene-card", "arm-button", "pause-button", "resume-button",
    "end-button", "direct-panel", "live-progress", "routing-row", "speaker",
    "listener", "input-label", "turn-text", "send-button", "input-help",
    "solo-status", "recent-turns"
  ];
  const elements = new Map();
  for (const id of ids) elements.set(id, makeElement("div", id));
  elements.get("scene-mode").value = "pair";
  elements.get("bystanders").value = "exclude";
  elements.get("turn-length").value = "normal";
  elements.get("max-turns").value = "4";
  return {
    elements,
    getElementById(id) { return elements.get(id) || null; },
    createElement(tag) { return makeElement(tag, ""); }
  };
}

test("loads cast/status via bridge, arms Pair, sends turn, pauses, and ends", async () => {
  const doc = makeDoc();
  const calls = [];
  let currentStatus = {
    ok: true,
    playthroughActive: true,
    spectatorEnabled: true,
    phase: "off",
    scene: null,
    activeTurn: null,
    pendingSolo: null,
    recentTurns: []
  };

  const bridge = {
    async callRoute(method, path, options) {
      calls.push({ method, path, body: options ? options.body : undefined });
      if (method === "GET" && path === "cast") {
        return { httpStatus: 200, body: { ok: true, actors: [{ characterId: 12, name: "Mira" }, { characterId: 13, name: "Nils" }] } };
      }
      if (method === "GET" && path === "status") {
        return { httpStatus: 200, body: currentStatus };
      }
      if (method === "POST" && path === "arm") {
        currentStatus = {
          ...currentStatus,
          phase: "armed",
          scene: { id: "s1", mode: "pair", actors: [{ characterId: 12, name: "Mira" }, { characterId: 13, name: "Nils" }], includePlayer: false, maxTurns: 4 }
        };
        return { httpStatus: 200, body: currentStatus };
      }
      if (method === "POST" && path === "send") {
        currentStatus = {
          ...currentStatus,
          activeTurn: { turnId: "t1", speakerName: "Mira", listenerName: "Nils", turnNumber: 1, maxTurns: 4 }
        };
        return { httpStatus: 200, body: currentStatus };
      }
      if (method === "POST" && path === "pause") {
        currentStatus = { ...currentStatus, phase: "paused", activeTurn: null };
        return { httpStatus: 200, body: currentStatus };
      }
      if (method === "POST" && path === "end") {
        currentStatus = { ...currentStatus, phase: "off", scene: null, activeTurn: null };
        return { httpStatus: 200, body: currentStatus };
      }
      return { httpStatus: 404, body: { ok: false } };
    }
  };

  const ui = app.init(doc, { bridge, setTimeout: () => 1, clearTimeout: () => {} });
  await ui.ready;

  // Spectator warning shown for Pair when spectatorEnabled=true.
  assert.equal(doc.getElementById("spectator-banner").hidden, false);
  assert.equal(doc.getElementById("arm-button").disabled, true);

  // Select Mira and Nils.
  const chips = doc.getElementById("actor-options").children;
  assert.equal(chips.length, 2);
  chips[0].children[0].checked = true;
  await chips[0].children[0].dispatch("change");
  chips[1].children[0].checked = true;
  await chips[1].children[0].dispatch("change");
  assert.equal(doc.getElementById("arm-button").disabled, false);

  await doc.getElementById("arm-button").dispatch("click");
  assert.equal(doc.getElementById("phase").textContent, "Armed");
  assert.equal(doc.getElementById("direct-panel").hidden, false);

  doc.getElementById("turn-text").value = "Ask about the gate.";
  await doc.getElementById("send-button").dispatch("click");
  const sendCall = calls.find((c) => c.method === "POST" && c.path === "send");
  assert.equal(sendCall.body.text, "Ask about the gate.");
  assert.equal(sendCall.body.speakerCharacterId, 12);
  assert.equal(sendCall.body.listenerCharacterId, 13);
  assert.equal(typeof sendCall.body.requestId, "string");
  assert.ok(sendCall.body.requestId.length > 0);

  await doc.getElementById("pause-button").dispatch("click");
  assert.equal(doc.getElementById("phase").textContent, "Paused");

  await doc.getElementById("end-button").dispatch("click");
  assert.equal(doc.getElementById("phase").textContent, "Off");
});

test("Solo mode disables includePlayer, hides maxTurns/actions, and hides window nav in web mode", async () => {
  const doc = makeDoc();
  const fetchCalls = [];
  const fakeFetch = async (url, init) => {
    fetchCalls.push({ url, method: init.method });
    return {
      async json() {
        if (url.endsWith("/cast")) return { ok: true, actors: [{ characterId: 10, name: "Lydia" }] };
        return { ok: true, phase: "off", scene: null, activeTurn: null, pendingSolo: null, recentTurns: [], spectatorEnabled: true };
      }
    };
  };

  const ui = app.init(doc, { bridge: null, fetch: fakeFetch, apiBase: "/api/v1/plugin/private-conversation", setTimeout: () => 1, clearTimeout: () => {} });
  await ui.ready;

  assert.equal(doc.getElementById("window-nav").hidden, true);
  assert.equal(fetchCalls.length, 2);

  doc.getElementById("include-player").checked = true;
  doc.getElementById("scene-mode").value = "solo";
  await doc.getElementById("scene-mode").dispatch("change");

  assert.equal(doc.getElementById("include-player").disabled, true);
  assert.equal(doc.getElementById("include-player").checked, false);
  assert.equal(doc.getElementById("max-turns-field").hidden, true);
  assert.equal(doc.getElementById("allow-actions-field").hidden, true);
  assert.equal(doc.getElementById("spectator-banner").hidden, true);
});
