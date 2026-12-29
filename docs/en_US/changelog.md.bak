# Surveillance Equipement V2 changelog

Dates and times are those of publication (Paris time).

## 2026-12-28 12:30
- Logs translated: in **English** when the Jeedom system language is English, in French otherwise (dictionary `core/config/logs_en_US.json`). The headings in square brackets are translated into English (see the documentation).
- Documentation in English (`docs/en_US`).
- Interface translated into English (`core/i18n/en_US.json` completed: equipment and panel screens, Actions tab, error messages). Command names are translated when an equipment is created; existing equipments keep their names.

## 2026-12-27 22:00
- Log: the "state change" line is no longer written at each check. It only appears on a real change (`state change: start` / `stop`); each check only shows `current state = … ; counter = …`, and the duplicate line about the delay before stop is removed.
- Log: the action command line is now `<equipment> : [ACTION] command executed: <command>`, like the others.

## 2026-12-27 19:30
- New action command "RAZ Alarmes (code alarme)": resets the alarm code, the Alarm command and the repetitions, whatever the state of the equipment, without running actions and without touching the configuration.
- **Cumulative** inactivity duration: it is no longer reset to 0 at start; the value is kept (frozen) during the run and restarts from that value at the next stop. Only "RAZ Durée Inactivité" (or the periodic reset) sets it back to 0. Alarm 64 therefore compares the total with the maximum. Alarms 2 and 4 and the per-run running time are unchanged.
- The "RAZ Durée Fonctionnement" and "RAZ Durée Inactivité" commands now act whatever the state of the equipment (no more "ignored").
- Clearer action log: `[ACTION] executed: <readable command> (state 0→1: start …) options->…` instead of `type->etat/etat Sens->0/0`; the "action being prepared" line is removed.
- Documentation: "Errors" and "FAQ" sections removed; added cumulative durations and "RAZ Alarmes".

## 2026-12-27 15:20
- `info.json` aligned with the official Jeedom template: plugin version (2026.12.27), GPL-3.0 licence, description per language, documentation and changelog links.

## 2026-12-27 14:10
- The per-equipment lock is released while actions run (they can be slow) and taken again afterwards, with the times and totals read again: a slow action no longer blocks the cron or the other checks. Maximum wait reduced to 5 s as a last resort.

## 2026-12-27 13:50
- Fix: the per-equipment lock no longer waits indefinitely (8 s maximum), which could block the cron and cause the "MySQL server has gone away" error.

## 2026-12-27 13:30
- Fix: when the equipment stopped, the displayed inactivity duration could be computed from the previous stop (e.g. 14 h instead of 0) for one minute. The cron now reloads the equipment after the check.
- The alarm cron and the commands (reset, counter +/-) are also protected by the per-equipment lock: no more simultaneous changes overwriting each other.

## 2026-12-26 22:20
- Tile: the inactivity durations are placed under the activity durations, and the RESET buttons are grouped at the bottom. The order is also applied to existing equipments at their next save.

## 2026-12-26 21:40
- The repetition of an alarm stops as soon as its condition is no longer true (alarm 2 is never repeated).
- Fix: a check is no longer run twice at each value change (per-equipment lock, duplicate trigger ignored, duplicate listeners deleted).
- Fix: internal saves (states, counters) no longer trigger the creation of the commands and of the listener again.
- Logs: durations are named ([TIME] heading) and given in seconds.

## 2026-12-26 17:16
- Dedicated log: debug level forced for this file only, "View log" link hidden if the box is unchecked.
- More readable debug logs: headings in square brackets, wording in French, separator at each check.

## 2026-12-26 16:02
- Two action commands: "RAZ Durée Fonctionnement (alarmes 2 et 4)" and "RAZ Durée Inactivité (alarme 64)".

## 2026-12-26 09:16
- "Dedicated log" option: a log file specific to each equipment (check box per equipment).

## 2026-11-16 22:16
- Debug logs update.

## 2026-11-15 21:58
- First version: Jeedom 4.4+ / PHP 8 compatibility, plugin renamed `surveillancev2`.
- Alarm 64 (inactivity too long), duration settable per day.
- Common alarm check frequency.
- Optional repetition of each alarm, common period.
- Actions filtered by alarm number.
- Periodic reset of the activity and inactivity times.
- Configuration and Logs buttons, detailed debug logs.
- New layout of the configuration screen.
