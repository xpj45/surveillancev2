# Equipment Monitoring V2 plugin (id: surveillancev2)

# Description

The **Surveillance Equipement V2** plugin (Equipment Monitoring V2) monitors a piece of household equipment (TV, water heater, washing machine, freezer…) from a Jeedom command:

- a **binary** command (running / stopped state);
- or an **analog** command (power, temperature…), with start and stop thresholds.

It computes the **activity time**, the **inactivity duration** and the **number of cycles**, raises **alarms** (7 types, identified by a code) and runs **actions** (switch on a lamp, send a notification…) according to the state or the alarm.

This version is a continuation of the *Surveillance Equipement* plugin (ethalsurveillance) for **Jeedom 4.4 and later (PHP 8)**. It notably adds:

- the **inactivity too long** alarm (code 64);
- a **check frequency** common to all alarms;
- optional **repetition** of each alarm;
- actions **filtered by alarm number**;
- **periodic reset** of the activity and inactivity times;
- **detailed logs** to understand each decision of the plugin.

> **Important** — when installing from a zip file, the **plugin logical ID must be exactly `surveillancev2`** (otherwise Jeedom shows "Plugin not found"). After an update, press **Ctrl+F5** to reload the interface.

> **Note** — the screenshots and the names of the commands and fields are those of the French interface; they are translated by Jeedom according to the language of your system.

# Configuration

After installation, enable the plugin then go to **Plugins → Monitoring → Surveillance Equipement V2**. The page offers the **Add**, **Configuration** (plugin configuration page) and **Logs** (opens the `surveillancev2` log directly) buttons.

Each equipment has three tabs: **Equipment**, **Commands** and **Actions**.

## Equipment tab

### Upper part: the equipment and the monitored command

| Field | Role |
|---|---|
| Equipment name, Parent object, Category, Enable, Visible | Usual Jeedom settings. |
| Dedicated log | Check box: the equipment writes to **its own log file** (see the Logs section) instead of the general log. The **View log** button opens the relevant log. |
| Command type | **Binary** (0/1 state) or **Analog** (numeric value). |
| Equipment command | Info command to monitor. The button on the right opens the command selector; you can also type `#id#` directly. |
| Invert (binary) | Inverts the meaning of the command (0 = running). |
| General counter (analog) | For a cumulative measure (general counter): see the log for the details of the processing. |
| Inactive monitoring value (analog) | Low threshold: at this value or below, the equipment is considered stopped. |
| Inactive monitoring delay (min) | The value must stay below the low threshold for this delay before switching to stopped (avoids false stops, for example a compressor cycle). |
| Active monitoring value (analog) | High threshold: at this value or above, the equipment is considered running. |

**Binary equipment**

![binary equipment](../images/equipement-logique.png)

**Analog equipment**

![analog equipment](../images/equipement-analogique.png)

### Lower part: alarms per day

The **Default, Monday … Sunday** tabs contain the alarm settings. An **empty** day uses the value of the **Default** tab, so you only need to fill in a day to give it a specific behavior.

| Field | Alarm (code) |
|---|---|
| Min active monitoring time (min) | **2**: the equipment stops before this running time. Also used by alarm **1** (not started at the planned time + min time). |
| Max active monitoring time (min) | **4**: the running time exceeds this time. |
| Max inactivity duration (min) | **64**: the equipment is stopped and the **cumulative inactivity duration** exceeds this duration (see "Cumulative durations"). |
| Planned inactive monitoring time (HHMM) | **8**: the equipment is not stopped at the planned time. |
| Planned running time (HHMM) | **16**: the equipment is not started at the planned time. |
| High counter value | **32**: the cycle counter reaches this value. |

A value of **0 or empty disables** the alarm concerned.

In the **Default** tab, a **Repeat alarms** column offers **one box per alarm** (on the line of its field): **checked**, the alarm actions are run again every period while it is active; **unchecked**, they run only once. This setting applies to all days. Alarm 1 has its own box next to the "Planned monitoring time" field (General counter mode).

### Right column: settings common to the alarms

| Field | Role |
|---|---|
| Alarm check frequency (min) | Frequency at which the alarms (1, 4, 8, 16 and 64) are evaluated. Default: 5 min. An alarm can therefore arrive up to this duration after its threshold. |
| Alarm repetition (min) | Repetition period, **the same for all alarms** (the "Repeat" boxes are in the Default tab). Default: 15 min. |
| Reset every (days, 0 = never) | Period of the automatic reset. |
| Reset | **Activity time** and **Inactivity duration** boxes: choose what is reset. |

## Commands tab

The plugin automatically creates the following commands:

![commands](../images/commandes.png)

The **info** commands can be used in scenarios, widgets and history; the **action** commands (counter, resets) can be run by hand or from a scenario.

## Actions tab

This tab defines what the plugin does when the state or the alarm changes.

![actions](../images/actions.png)

Each line contains, from left to right:

1. **Enable box**: unchecked, the action is ignored (the log says so).
2. **Type**: **State** (running/stopped change) or **Alarm**.
3. **Invert**: the action runs in the opposite direction (see below).
4. **Alarm codes** (Alarm type only): list of numbers (`4`, or `4,64`). **Empty = all alarms.**
5. **Command** to run (command selection and scenario keyword buttons).
6. **Options** of the command (message, title, slider…).

| Type | Invert unchecked | Invert checked |
|---|---|---|
| State | the equipment **starts running** | the equipment **stops** |
| Alarm | an alarm **is raised** | the alarm **ends** (reset) |

Rules for **Alarm** type actions:

- A **filtered** action (codes filled in) runs as soon as **one of its codes** becomes active, even if another alarm was already in progress.
- An action **without filter** runs for the **first** alarm (change from "no alarm" to "alarm"), and at each repetition.
- At the **end of the alarm** (Invert checked), a filtered action only runs if one of its codes was active.

# How it works

## State changes to "running"

- The **State** command changes to 1, the **Active at** and **Counter** (+1) commands are updated and the running timer starts.
- The **inactivity duration is not reset to 0**: the stop period that ends is added to the total, which stays displayed (frozen) during the run. Only the "RAZ Durée Inactivité" (reset inactivity duration) command, or the periodic reset, sets it back to 0.
- If an alarm was active, it is **reset**: Alarm and Alarm Code commands set to 0, "alarm end" actions run, repetition counters cleared.
- The alarm 32 test (high counter) is performed.
- State type actions (normal direction) are run.

## State changes to "stopped"

- The **State** command changes to 0, **Inactive at** is updated, the **active time** is added to the **total active time**.
- Alarms **2** (stop before min time) and **4** (max time exceeded) are tested.
- Inverted State type actions are run.

## Periodic alarm check

The plugin runs every minute. Every **N minutes** (check frequency) it tests:

1. alarms **1**, **4**, **8**, **16** and **64**;
2. then the **repetition** of the active alarms whose "Repeat" box is checked.

Every minute, the **Active Time**, **Total Active Time** and **Inactive Time** commands are also updated.

## Alarm codes

The **Alarm Code** command is the **sum** of the active codes (e.g. 68 = alarms 4 and 64). The **Alarm** command is 1 as soon as at least one code is active.

![alarm codes](../images/codes-alarme.png)

## Alarm repetition

For each alarm whose box is checked, as long as its code stays active, the plugin runs **all the relevant alarm actions** again (filtered on this code, or without filter) at each "Alarm repetition" period. The repetition stops as soon as the **alarm condition is no longer true**:

| Alarm | Repeated as long as… |
|---|---|
| 1 | the equipment has still not started |
| 2 | never repeated (one-off event at stop) |
| 4 | the equipment is running and the max time is exceeded |
| 8 | the equipment is running during the planned stop window |
| 16 | the equipment is stopped during the planned running window |
| 32 | the counter is greater than or equal to the threshold |
| 64 | the equipment is stopped and the cumulative inactivity duration exceeds the max |

The code stays displayed in "Alarm Code" until it is reset (equipment restart, automatic reset of the inactivity, or RESET commands, including "RAZ Alarmes"), but its actions are no longer run again. The log then says `condition no longer true, repetition stopped`.

## Periodic reset

If "Reset every" is greater than 0 and at least one box is checked:

- the **countdown starts** at the first check following the save;
- every N days (24 h periods, not at midnight):
  - **Activity time**: the total active time restarts from 0 (if the equipment is running, it restarts from 0 and keeps growing); the time of the current run is not modified;
  - **Inactivity duration**: the total restarts from 0, **whatever the state of the equipment** (when stopped, counting restarts from now), and the alarm code **64** is cleared.

## Cumulative durations

- **Inactivity duration**: it is **added up** from one stop to the next. When stopped, it increases; at restart, the value is **kept and frozen** (it is not reset to 0); at the next stop, it restarts from that value. It only returns to 0 through the "RAZ Durée Inactivité" command or the periodic reset. Example: with a max of 5 min, three stops of 2 min raise alarm **64** at the third stop, unless reset in between.
- **Total activity time**: it is added up the same way (run after run) until "RAZ Tps Actif Total" or the periodic reset.
- **Current running time** (alarms **2** and **4**): it is still computed **per run** and restarts from 0 at each start. Its behavior has not changed.

### Reset by an action

These **action** commands can be run by hand, from a scenario or from the Actions tab. **They always act, whatever the state of the equipment** (running or stopped):

| Command | Effect |
|---|---|
| **RAZ Durée Fonctionnement (alarmes 2 et 4)** (reset running time) | The current running time is reset to 0 and codes **2** and **4** are cleared (they may be raised again). When running, the current run restarts from 0; when stopped, the kept value of the last run is cleared. The total activity time is not modified. |
| **RAZ Durée Inactivité (alarme 64)** (reset inactivity duration) | The cumulative inactivity duration is reset to 0 and code **64** is cleared. When stopped, counting restarts from now; when running, the value stays at 0 until the next stop. |
| **RAZ Alarmes (code alarme)** (reset alarms) | Resets the **alarm code** to 0 (value of "Alarm Code" and internal memory of the active codes), the **Alarm** command and the repetition cycles. The equipment configuration is not modified and **no action is run** (no "alarm end" actions). If an alarm condition is still true, it is raised again at the next check. |
| **RAZ Tps Actif Total** / **RAZ Compteur** / **RAZ Tout** | Manual resets of the total activity time and of the counter. |

Each reset writes a `[RESET]` line in the log. Save the equipment once so that the new commands are created.

# Use cases

## Monitor the running time of the television

- **Binary** command type on the state of the socket or of the TV.
- **Max time**: 240 min → alarm 4 if the television stays on for more than 4 h.
- **Alarm** action, codes `4`, notification on your phone; check **Repeat 4** to be reminded every 15 min.

## Monitor your water heater (power measure)

- **Analog** type, power command of the water heater.
- **Inactive monitoring value** 10 W with a **delay** of a few minutes, **active value** 50 W.
- **Planned inactive monitoring time** (alarm 8): the water heater must be stopped after the off-peak hours.
- **Max inactivity duration** (alarm 64): alert if the water heater has not been heating at all for 24 h, with **Repeat 64** checked.

## Count the cycles of a washing machine

- **Analog** type on the socket power, with a stop **delay** long enough not to count two cycles during pauses.
- The **Counter** command gives the number of cycles; **High counter value** (alarm 32) warns when a cleaning wash is needed; **RAZ Compteur** after maintenance.

## Check that a freezer is still powered

- Monitor its socket in **analog**; a **max inactivity duration** of 12 h raises alarm 64, repeated every 15 min until the power is back (the equipment restarts, the alarm ends automatically).

# Logs

The plugin writes to the **surveillancev2** log (**Analysis → Logs → surveillancev2**, or the **Logs** button of the plugin page). To see the details of the decisions, set the plugin log level to **Debug** (plugin Configuration page → Logs and monitoring → log level), then trigger a new check.

![logs](../images/logs.png)

## Language of the logs

The log messages follow the **language of the Jeedom system** (Settings → System → Configuration → Interface): **English** if the system language is English (en_US), **French** for any other language. The translation is in `core/config/logs_en_US.json`.

The headings in square brackets are translated as follows:

| French | English |
|---|---|
| `[VÉRIF]` | `[CHECK]` |
| `[ALARMES]` | `[ALARMS]` |
| `[CODE ALARME]` | `[ALARM CODE]` |
| `[FIN ALARME]` | `[ALARM END]` |
| `[TEMPS]` | `[TIME]` |
| `[LECTURE]` | `[READ]` |
| `[RAZ]` | `[RESET]` |
| `[CRON]`, `[ACTION]` | unchanged |

## One log per equipment ("Dedicated log" option)

By default, all equipments write to the general `surveillancev2` log, and each line starts with the equipment name (the search box of the logs page lets you filter).

By checking **Dedicated log** in the Equipment tab (upper block) then saving:

- the equipment writes to **its own file**, named after its name at the time of the save (e.g. `surveillancev2_lumiere_ext_av`);
- the file name **no longer changes** if you rename the equipment;
- the **View log** button of the equipment opens this file (or the general log if the option is unchecked);
- the file uses the **log level** set for the plugin (Debug, Info…); if you change this level, it is copied at the next execution of the plugin;
- the file is deleted when the equipment is deleted.

Unchecking the option sends the messages back to the general log; the old dedicated file stays visible in the log list until you delete it from the Jeedom logs page.

## Structure of a line

`[date time] LEVEL  <equipment name> : <context> : <message>`

- **Level**: `DEBUG` (normal detailed operation), `ERROR` (problem to handle).
- **Context**: where the line comes from (see below).

## The contexts

| Context | Meaning |
|---|---|
| `[CRON]` | Each-minute run: which command is monitored and whether `checkequipement` is called directly. |
| `──────── Check started (equipment id …, trigger: …)` | The plugin starts working. `trigger: cron` = triggered by the minute run (analog equipment); otherwise the Jeedom **listener** called it following a value change of the monitored command. |
| `[CHECK]` | Analysis of the value read: current state and counter, thresholds, delay before stop; `state change: start` or `stop` only when the state really changes. |
| `[ALARMS]` | Periodic evaluation of the alarms (check frequency), tests, repetitions. |
| `[ACTION]` | Choice of the actions to run or ignore. |
| `[ALARM CODE]` / `[ALARM END]` | Activation of an alarm code / reset of the alarms. |
| `[TIME]` | Computed durations, with their name and value in seconds: `[TIME] current running time = 01:10:28 (4228 s)`, `total activity time`, `inactivity duration`. |
| `[READ]` | Reading of the internal commands (state, alarm…); a "not initialized" value is set back to its default. |
| `[RESET]` | Resets (periodic or by command). |

A `────────` line marks the start of each check.

Dedicated log: if the box is checked for an equipment, its log file is automatically at debug level (the other logs of the plugin keep the level set in the plugin configuration). The "View log" button only appears if the box is checked and the equipment is saved.

## Reading an alarm test

Each tested alarm produces a `TEST …` line listing **each condition** with **YES** or **no**, then the result:

```
[ALARMS] TEST alarm 4 (max time exceeded) : running time 36060 s >= max time 36000 s = YES ;
state=1 (running) = YES ; max time(600 min) != 0 = YES => TRIGGERED
```

The alarm is only raised if **all** the conditions are YES. Just spot the "no" to understand why an alarm does not go off.

## Useful lines to know

| Line | Explanation |
|---|---|
| `next alarm check in 300 s (frequency 5 min)` | Normal: the alarms are only evaluated at the set frequency. |
| `raw value read from … -> '60' (type numeric)` | Value actually read on the monitored command. |
| `state = 0 ; value read = 60 ; stop threshold = 10 ; start threshold = 50` | Current state, value read and thresholds: 60 ≥ 50 → change to running. |
| `value 8 <= stop threshold 10 => start of the delay before stop (…)` / `delay before stop cancelled` | Confirmation delay before declaring the stop. |
| `[ALARM CODE] code added to the alarm code: 4` | Code 4 is added to the Alarm Code. |
| `[ACTION] looking for actions of type->alarm direction->0 among 6 configured action(s)` | Start of the choice of actions. |
| `action … ignored (reserved for alarms 64, current alarm 4)` | The "Alarm codes" filter of the action does not match. |
| `action … ignored (no filter: executed only at the first alarm)` | Another alarm was already active. |
| `action … ignored ("Enable" box unchecked)` | The action is disabled. |
| `[ACTION] executed: <command> (state 0→1: equipment start) options->{…}` | The action was run, with the transition that caused it: `state 0→1` start, `state 1→0` stop, `alarm 0→1` trigger (with the code), `alarm 1→0` alarm end. The command is shown in readable form with its identifier. |
| `alarm 4 : condition no longer true, repetition stopped` | The alarm condition has disappeared: its actions are no longer repeated. |
| `repetition of alarm 4 (period 15 min)` / `repeated in 420 s` | Repetition done / time left before the next one. |
| `[RESET] periodic …` | Automatic reset (or initialization of the countdown). |
| `[RESET] inactivity duration reset to 0 (…)` / `[RESET] alarm code reset to 0 (…)` | Reset by action command, with the state of the equipment and the previous alarm code. |
| `[ALARMS] alarm code 64 cleared` | End of alarm 64 after the inactivity reset. |
| `duplicate trigger ignored (value …)` | Jeedom reported the same value change twice: the second one is ignored. |
| `duplicate listener deleted, id = …` | Cleaning of an extra listener for this equipment. |
| `no monitored command set, listener not created` | Equipment saved without a monitored command: set the command. |

# Changelog

See [the list of changes](changelog.md).
