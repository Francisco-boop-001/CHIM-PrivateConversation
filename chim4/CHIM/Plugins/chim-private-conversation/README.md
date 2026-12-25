# Private Conversation for CHIM

**PRE-ALPHA port.** This folder is Private Conversation (PCV) for CHIM, the new CHIM (4.0.0 Beta). The
CHIM (Legacy) version in `server/` is unchanged. Both can stay in this repository; install the one that matches
your CHIM.

Want two NPCs to trade gossip while the Dragonborn stays out of it, or one to think aloud to no one? Stage the
scene on the Plugin Page or in game, then send one ordinary line. That line starts the scene.

## Install

### CHIM

1. Download this repository (**Code > Download ZIP** on GitHub). No release ships the CHIM build yet: the files on
   the Releases page are CHIM (Legacy) packages.
2. Install the `chim4/` folder from the download as one MO2 or Vortex mod, so `CHIM/Plugins/chim-private-conversation/`
   lands directly under the game's `Data/`. This plugin has no ESP, Papyrus or DLL.
3. Start Skyrim with CHIM. CHIM uploads the plugin to the CHIM server and turns it on when the game connects.
4. Open it from **CHIM menu > Plugins > Private Conversation > Open** in game, or **Settings > Tools > Server
   Plugins > Private Conversation > Open** in the browser.

Until a release ships the CHIM build, Server Plugins may show the latest CHIM (Legacy) release as this plugin's
update, and its **Download** button opens a Releases page with only CHIM (Legacy) packages. Ignore it, and update by
installing the `chim4/` folder from a new download.

### CHIM (Legacy)

Unchanged: follow [Install and update](../../../../README.md#install-and-update) in the main README.

## Use

1. Open the page. Wait for **No scene is staged** and the NPC list (the NPCs the game last saw around you, and
   your party).
2. Choose a mode:

   | Mode | Cast |
   | --- | --- |
   | **Pair** | NPC A and NPC B. |
   | **Group** | NPC A and B, plus optional C and D. An unavailable member is dropped while two remain. |
   | **Free Scene** | Up to **How Many (Free Scene)** of the nearest NPCs CHIM knows, fixed when the scene starts. |
   | **Solo Reflection** | One **Reflecting NPC** who thinks aloud, addressed to no one. |

3. Set **Exclude The Player** (Pair and Group), **Other NPCs** (**Exclude From This Conversation** or **Present But
   Silent**), an optional **Scene Card** (one line, up to 300 characters), **Turn Length** and the actions the scene
   allows:

   | Group | CHIM actions | Notes |
   | --- | --- | --- |
   | **Personal Actions** | `consume` (eat or drink something the NPC carries), `toast`, `take_seat` | Any mode. None of them targets another actor. |
   | **Physical Actions** | `brawl`, `surrender` | Pair and Group with the player included only: CHIM's brawl is always with the player. |

   With neither, the scene is talk only. Every other CHIM action (attack, gifts, following, travel, crime, trade and
   the rest) is hidden during the scene.
4. Click **Arm Or Update On Next Input**. This queues the scene; it does not start dialogue.
5. Send one ordinary typed or spoken line in game. That line starts the scene and goes to the member who opens:
   the member named earliest in your line, else **Who Speaks First**, else NPC A (Free: the NPC you face if a
   member, else the nearest).
6. Click **End Now**, type `end scene`, or type `wrap up: <how they part>` for one closing line. In Solo, `wrap up`
   ends the reflection.

A staged scene expires after 15 minutes, an active one after an hour without a scene turn. The page checks again
every 15 seconds while it is visible.

**Show In-Game Notices** is on the in-game page under **Settings**, and on **Server Plugins**.

### With Mind Poisoning

When the CHIM version of Mind Poisoning (`mind-poisoning`) is installed and on, a Solo Reflection changes the
reflecting NPC's own opinions of the people it talks about. Private Conversation keeps the lines CHIM reports as
played and hands each reply to Mind Poisoning's `reflection` service (version 2) once the reply is over: when its
lines add up to the reply, at your next line, or when the scene ends. Only the NPC's answer to your line is a
reflection: its combat barks, idle lines, greetings, comments and other plugins' turns during the scene are never
handed over, and neither is a played line that is not part of the reflection's text. Mind Poisoning judges it in its
own worker.
Without Mind Poisoning nothing changes. The hand-off is logged under `Plugin:chim-private-conversation`.

## How the CHIM (Legacy) version maps to CHIM

| CHIM (Legacy) | CHIM |
| --- | --- |
| `preprocessing.php` and `prerequest.php`: start the staged scene on the next Standard input, pick the opener, switch the NPC profile | `dialogue.request.received`: checks the cast against the NPCs present for the line and sends it to the opener with `withListener()` |
| `context_pre.php`, `context.php`, `json_response_custom.php`: scene context, audience, listener enum, action list | `dialogue.context.sections`: the `private_conversation` prompt section, `withForcedListener()` for a pair, bystanders left out of the nearby lists, `withoutActions()` for everything the scene's action groups do not allow |
| Scene action groups and `pcvSceneActionPostFilter` | Personal and Physical mapped to CHIM's actions; `withoutActions()` hides the rest, including the built-in actions CHIM adds after the hook. The per-target filter is not needed: none of the allowed CHIM actions takes an actor target. |
| `reflection.php`, `reflection_receipt.php`, the `_speech` ACK, `postrequest.php`, `prepostrequest.php` | `dialogue.line.spoken` and `dialogue.reply.completed` keep the reflecting NPC's played lines; Mind Poisoning's `reflection` service judges them (optional, `suggests`) |
| Rechat clamping, solo "no rechat", background narration pause | `dialogue.unprompted.decide`: Rechat narrowed to members, skipped for Solo and after a wrap-up; idle lines, comments, narration, Director moments and greetings wait while bystanders are excluded |
| `end scene` and `wrap up: ...` | The same commands, read in `dialogue.request.received` |
| `index.php` Plugin Page, CSRF form, state readback | `web/index.php` page and `ingame/index.html` in-game page, both drawing `assets/scene-form.js` over the routes `GET state`, `POST arm`, `POST end`. A page drawn for another playthrough is refused with 409. |
| File state under a private temp root, per playthrough identity | `saveStore()`, per playthrough, rewound by loading an older save |
| Background and wide presence reports | The line's own present actors, and the game's last nearby report for the page's list |
| `log.php`, Operational logs page, `diagnostics.php` | Lines under `Plugin:chim-private-conversation` in CHIM's Server Logs |

## Not ported yet

- **The Intimate action group and the SHARMAT listener pin** (`AIAGENTNSFW_FORCE_SCENE_LISTENER`): SHARMAT is not
  part of CHIM, so they are left out.
- **Physical actions between members**: CHIM (Legacy) allowed a brawl between two members. CHIM's `brawl` and
  `surrender` are always against the player, so Physical needs the player in the scene.
- **Relax and the Drink idle**: CHIM has no action for them. `consume` covers eating and drinking.
- **Other plugins' content actions** (`content.actions` in their manifests): CHIM adds them to the list after the
  hook, and the plugin API cannot list their names, so they are not hidden. The prompt still asks for the offered
  scene actions only. Actions of other plugins' `ActionProvider`s are hidden.
- **The installation guard and duplicate-copy recovery** (`installation_guard.php`): CHIM installs one copy per
  plugin id.
- **Stopping Continue Speaking**: CHIM (Legacy) stopped a continue request in Solo and when the player was
  excluded. No CHIM hook can stop it. CHIM sends Continue Speaking (`input_mode: "continue"`) as an observation
  turn, and `dialogue.request.received` runs only when there is no observation (`api/v1/dialogue/request.php`,
  `$observation === null && $pluginTurnWire === null`). The later hooks (`dialogue.context.sections`,
  `dialogue.prompt.messages`, `dialogue.reply.text`) cannot skip a turn, and `ContextSectionsPayload` does not say
  the turn is a Continue Speaking turn. A member who continues still gets the scene rules, and the Rechat after it
  stays among the members (none in Solo). CHIM would need `dialogue.request.received` (or a new filter) to run for
  Continue Speaking with `skip()` and the input mode.
- **The listener enum for groups**: CHIM can fix one listener, so a pair's reply goes to the other member, while a
  group's addressee is asked for in the prompt and Rechat stays among the members.

## Differences

- In a scene that excludes the player, the player's line is still stored as the player's line; the prompt tells
  the model to treat it as scene direction. CHIM (Legacy) rewrote it as an instruction.
- A whispered or close line is refused while a scene is active, as Close and Whisper were in CHIM (Legacy).
- After five minutes of failed eligibility checks, the refused line also ends the scene.
- **Show In-Game Notices** (the in-game page and Server Plugins) shows a HUD line when a scene starts, ends or a line
  is refused.
- Nearby lists have only names. A member matches by its CHIM name or the name the game gave it on the scene's last
  line. When a bystander shares a member's name, only the nearest one of that name stays in the list.
- `end scene` right after a `wrap up:` line still ends the scene and reaches no NPC. Without a scene it is ordinary
  speech, as in CHIM (Legacy).
- A reflection goes to Mind Poisoning once per reply, not once per line; a line the game never played is left out.
- The hand-off follows Mind Poisoning's CHIM service contract, revision 2. Mind Poisoning's CHIM port offers the
  `reflection` service (version 2); the hand-off is not yet tested against it.

## Files

| Path | Purpose |
| --- | --- |
| `plugin.json` | Manifest: hooks, the one setting, `suggests` Mind Poisoning, the page and the in-game page |
| `src/PrivateConversationPlugin.php` | Registers the hooks and the `state`, `arm` and `end` routes |
| `src/SceneRouting.php` | The three dialogue filters and the scene's action groups |
| `src/ReflectionHandoff.php` | Solo Reflection lines for Mind Poisoning |
| `src/SceneStore.php` | Scene state in `saveStore()`, form checks, the NPC list |
| `src/SceneText.php` | Commands, opener choice and the prompt lines |
| `web/index.php` | The page on Server Plugins |
| `ingame/index.html` | The page in the in-game Plugins window |
| `assets/scene-form.js` | The form both pages share |
