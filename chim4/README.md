# Private Conversation for CHIM 4

Clean, native CHIM `v4.0.0-beta.1` plugin (`private-conversation` `0.2.0-beta.1`) for private NPC scenes and Solo self-reflections.

Legacy PCV `0.1.25` (under `server/`) remains separate and untouched.

## What it does

- **Solo (1 NPC):** Queues a short first-person reflection via the `solo-fixed-say` background worker. Uses `core()->npcs()->get()`, up to 4 memories, up to 6 recent spoken lines, the NPC's `dialogue.reply_language`, `llm()->chat()`, and `game()->say(..., ['voice' => true])`. The Player is not addressed as a dialogue partner.
- **Pair / Group / Free (2–6 NPCs):** Uses CHIM's native full plugin turns (`game()->startTurn(..., ['length' => 'full', 'rechat' => false])`). One send starts an automatic alternating (Pair) or round-robin (Group/Free) exchange up to the configured **Turns per send** (default 4 for Pair, 1 for Group/Free).
- **Scene isolation & options:**
  - Filters out unrelated conversation history and applies `exclude` or `silent` bystander guidance.
  - Supports **Include me in the scene** (off in Solo), **Scene card**, **Turn length** (`short` / `normal` / `long`), and **Allow CHIM actions** (off by default; hides known actions within CHIM's 128-name budget).
  - **Pause**, **Resume**, **End scene**, ordinary player input, or loading a save stop future automatic turns.
- **Both UIs included:** Available in-game (`ingame/index.html` via PrismaUI `plugin_bridge.js`) and in the CHIM web UI (`/ui/plugin/private-conversation/web/`).

## Build & install

Build the MO2 ZIP from the worktree root:

```powershell
python tools/chim4/package.py build --output-dir artifacts/chim4-beta1-clean
```

Install `artifacts/chim4-beta1-clean/private-conversation-0.2.0-beta.1-chim4.zip` with MO2 (places `CHIM/Plugins/private-conversation/` under `Data/`), then scan and enable **Private Conversation** in CHIM **Server Plugins**.

## Practical limits

- **Pair / Group / Free** require CHIM global **Player Spectator** (`player.spectator`) turned off. Solo does not need it.
- Nearby actors can still hear in-game audio normally; CHIM's memory and physical witness behavior are unchanged.
- Action hiding uses CHIM's 128-name `withoutActions()` API; dynamic or overflow actions can remain.
- Already-queued speech cannot be cancelled by PCV.
- This clean rebuild uses CHIM's public APIs without modifying CHIM Core. It still needs a live test pass in your CHIM 4 + Skyrim setup for real LLM, TTS, and playback verification.
