# Equipment Monitoring V2 plugin (id: surveillancev2)

# Description

The plugin monitors a piece of household equipment (TV, water heater, washing machine, freezer…) from a Jeedom command:

- a **binary** command (running / stopped);
- or an **analog** command (power, temperature…) with start and stop thresholds.

It computes the **activity time**, the **inactivity duration** and the **number of cycles**, raises **alarms** (7 types, identified by a code) and runs **actions** (switch on a lamp, send a notification…) according to the state or the alarm.

This version continues the *Surveillance Equipement* plugin (ethalsurveillance) initially developped by NextDom project but no longer supported.

# Configuration

Each equipment has three tabs: **Equipment**, **Commands** and **Actions**.

## Equipment tab

### The monitored command

| Field | Role |
|---|---|
| Dedicated log | The equipment writes to **its own log file** (see "Logs"). The **View log** button opens it. |
| Command type | **Binary** (0/1) or **Analog** (numeric value). |
| Equipment command | Info command to monitor (selection button, or type `#id#`). |
| Invert (binary) | Inverts the meaning of the command (0 = running). |
| General counter (analog) | Check it if the monitored command is a cumulative counter. |
| Inactive monitoring value | Low threshold: at this value or below, the equipment is stopped. |
| Inactive monitoring delay (min) | The value must stay below the low threshold for this delay before the stop is declared (avoids false stops). |
| Active monitoring value | High threshold: at this value or above, the equipment is running. |

![binary equipment](../images/equipement-logique.png)

![analog equipment](../images/equipement-analogique.png)

### Alarms per day

The **Default, Monday … Sunday** tabs set the alarms. An **empty** day uses the value of the **Default** tab. A value of **0 or empty disables** the alarm.

| Field | Alarm | Raised when… |
|---|---|---|
| Min active monitoring time (min) | **2** | the equipment stops before this running time. Also used by alarm **1** (not started at the planned time + min time). |
| Max active monitoring time (min) | **4** | the running time exceeds this duration. |
| Max inactivity duration (min) | **64** | the **cumulative inactivity** exceeds this duration (see "Cumulative durations"). |
| Planned inactive monitoring time (HHMM) | **8** | the equipment is not stopped at the planned time. |
| Planned running time (HHMM) | **16** | the equipment is not started at the planned time. |
| High counter value | **32** | the cycle counter reaches this value. |

In the **Default** tab, the **Repeat alarms** column has one box per alarm: checked, the alarm actions run again every period while it is active; unchecked, they run only once. This setting applies to all days.

### Common settings (right column)

| Field | Role |
|---|---|
| Alarm check frequency (min) | Alarms 1, 4, 8, 16 and 64 are evaluated at this frequency (default: 5 min). |
| Alarm repetition (min) | Repetition period, the same for all alarms (default: 15 min). |
| Reset every (days, 0 = never) | Period of the automatic reset. |
| Reset | **Activity time**, **Inactivity duration** and **Counter** boxes: what is reset. |

## Commands tab

The plugin creates the following commands. The **State** column shows the current value of each info command, refreshed automatically.

![commands](../images/commandes.png)

| Command | Role |
|---|---|
| Alarm / Alarm Code | 1 as soon as an alarm is active / sum of the active codes (e.g. 68 = alarms 4 and 64). |
| Active Time, Total Active Time, Inactive Time | Durations in seconds (and in H:M:S). |
| Active at / Inactive at | Time of the last start / last stop. |
| State | 1 running, 0 stopped. |
| Counter, Counter +, Counter - | Number of starts and manual correction. |
| Alarms on/off | Dashboard slider (0 = OFF, 1 = ON): see "Alarm switch". |
| Reset … | Resets (see "Resets"). |

**Info** commands can be used in scenarios, widgets and history; **action** commands can be run by hand or from a scenario.

## Actions tab

This tab defines what the plugin does when the state or the alarm changes.

![actions](../images/actions.png)

Each line contains: the **Enable** box, the **Type** (**State** or **Alarm**), the **Invert** box, the **alarm codes** (Alarm type: `4` or `4,64`; empty = all alarms), the **command** to run and its **options**.

| Type | Invert unchecked | Invert checked |
|---|---|---|
| State | the equipment **starts running** | the equipment **stops** |
| Alarm | an alarm **is raised** | the alarm **ends** |

For the **Alarm** type:

- an action **with codes** runs as soon as one of its codes becomes active, even if another alarm is already in progress;
- an action **without codes** runs for the **first** alarm, then at each repetition;
- at the **end of the alarm**, an action with codes only runs if one of its codes was active.

# How it works

## When the equipment starts

- **State** changes to 1, **Active at** is updated, **Counter** increases by 1 and the running timer starts.
- The **inactivity duration is not reset to 0**: the stop period that ends is added to the total, which stays displayed until the next stop.
- If an alarm was active, it is **reset** and the "alarm end" actions run.
- Alarm 32 (high counter) is tested, then the State actions run.

## When the equipment stops

- **State** changes to 0, **Inactive at** is updated and the run time is added to the **total active time**.
- Alarms **2** (stop before min time) and **4** (max time exceeded) are tested, then the State "stop" actions run.

## Periodic check

The plugin runs every minute and updates the displayed durations. Every **N minutes** (check frequency), it tests alarms **1, 4, 8, 16 and 64**, then runs again the active alarms whose "Repeat" box is checked.

## Alarm codes and repetition

**Alarm Code** is the sum of the active codes (e.g. 68 = 4 + 64). It stays displayed until a reset (equipment restart, periodic reset or reset commands).

![alarm codes](../images/codes-alarme.png)

An alarm whose "Repeat" box is checked runs its actions again every period, **as long as its condition remains true**:

| Alarm | Repeated as long as… |
|---|---|
| 1 | the equipment has still not started |
| 2 | never repeated |
| 4 | the equipment is running and the max time is exceeded |
| 8 | the equipment is running during the planned stop window |
| 16 | the equipment is stopped during the planned running window |
| 32 | the counter is greater than or equal to the threshold |
| 64 | the equipment is stopped and the cumulative inactivity exceeds the max |

When the condition is no longer true, the code stays displayed but its actions are no longer run.

## Cumulative durations

- **Inactivity duration**: it is added up from one stop to the next. It is frozen while the equipment runs and restarts from its value at the next stop. Example: with a max of 5 min, three stops of 2 min raise alarm **64** at the third one, unless reset in between.
- **Total active time**: it is added up the same way, run after run.
- **Current running time** (alarms **2** and **4**): computed **per run**, it restarts from 0 at each start.

## Resets

The following **action** commands act **whatever the state of the equipment**:

| Command | Effect |
|---|---|
| **Reset running duration (alarms 2 and 4)** | Resets the current running time to 0 and clears codes **2** and **4**. The total active time is not modified. |
| **Reset inactivity duration (alarm 64)** | Resets the cumulative inactivity to 0 and clears code **64**. When stopped, counting restarts from now. |
| **Reset alarms** | Resets the alarm code, the Alarm command and the repetitions, without running "alarm end" actions and without touching the configuration. An alarm whose condition is still true is raised again at the next check. |
| **Reset Total Active Time** | Resets the total active time **and** the current running time (Active Time) to 0, and clears codes **2** and **4**. If the equipment is running, the current run restarts from 0. |
| **Reset Counter** | Resets the counter to 0 and clears code **32** (high counter). |
| **Reset All** | Does the same as Reset Total Active Time and also resets the counter to 0. |

## Alarm switch

The **Alarms on/off** widget on the dashboard (ON / OFF image, one click toggles) enables or disables alarm evaluation (default: ON).

- **OFF**: no alarm is evaluated or repeated any more, and active alarms are reset to 0 (without running "alarm end" actions).
- **ON**: alarms are evaluated again at the next check.
- **State** actions (start / stop), durations, the counter and the reset commands are **not** affected.
- On an existing equipment, save it once to create the new commands.

**Periodic reset**: if "Reset every" is greater than 0 and a box is checked, the plugin resets the **total active time**, the **cumulative inactivity** (clearing code 64) and/or the **counter** every N days (24 h periods, not at midnight). The countdown starts at the first check after the save.

# Examples

- **Television**: Binary type, **Max time** 240 min → alarm 4 if it stays on for more than 4 h. Alarm action `4` with a notification, **Repeat 4** checked to be reminded every 15 min.
- **Water heater**: Analog type on power, inactive threshold 10 W (with a delay of a few minutes), active threshold 50 W. **Planned inactive monitoring time** (alarm 8) checks that it is stopped after the off-peak hours.
- **Washing machine**: Analog type, stop delay long enough not to count two cycles during pauses. **High counter value** (alarm 32) warns when a cleaning wash is needed; **Reset Counter** after maintenance.
- **Freezer**: monitored in analog, **max inactivity duration** of 12 h (alarm 64), repeated every 15 min until the power is back.

# Logs

The plugin writes to the **surveillancev2** log (**Analysis → Logs**, or the **Logs** button of the plugin page). To see the details of the decisions, set the plugin log level to **Debug** (plugin Configuration → Logs and monitoring), then trigger a new check.

![logs](../images/logs.png)

## Dedicated log

By default, all equipments write to the `surveillancev2` log (each line starts with the equipment name). If you check **Dedicated log** then save:

- the equipment writes to **its own file** (e.g. `surveillancev2_lumiere_ext_av`), named after its name at the time of the save and no longer changing afterwards;
- this file is automatically at **debug** level;
- the **View log** button opens it; unchecking the option sends the messages back to the general log;
- the file is deleted with the equipment.

## Reading the log

A line looks like this: `[date time] LEVEL  <equipment> : [HEADING] message`. The level is `DEBUG` (normal operation) or `ERROR` (problem to handle). A `────────` line marks the start of each check.

| Heading | Content |
|---|---|
| `[CRON]` | The each-minute run. |
| `[CHECK]` | Value read, thresholds, current state, delay before stop, state change. |
| `[ALARMS]` | Periodic evaluation of the alarms, tests and repetitions. |
| `[ACTION]` | Actions run or ignored. |
| `[ALARM CODE]` / `[ALARM END]` | Addition of an alarm code / reset of the alarms. |
| `[TIME]` | Computed durations, in seconds: `[TIME] inactivity duration = 00:11:00 (660 s)`. |
| `[READ]` | Reading of the internal commands. |
| `[RESET]` | Resets, periodic or by command. |

Each tested alarm produces a `TEST …` line listing **each condition** with **YES** or **no**. The alarm is only raised if **all** the conditions are YES; spot the "no" to understand why an alarm does not go off:

```
[ALARMS] TEST alarm 4 (max time exceeded) : running time 36060 s >= max time 36000 s = YES ;
state=1 (running) = YES ; max time(600 min) != 0 = YES => TRIGGERED
```

Useful lines:

| Line | Explanation |
|---|---|
| `next alarm check in 300 s` | Normal: alarms are only evaluated at the set frequency. |
| `value 8 <= stop threshold 10 => start of the delay before stop` | Confirmation delay before declaring the stop. |
| `action … ignored (reserved for alarms 64, current alarm 4)` | The "Alarm codes" filter does not match. |
| `action … ignored (no filter: executed only at the first alarm)` | Another alarm was already active. |
| `action … ignored ("Enable" box unchecked)` | The action is disabled. |
| `[ACTION] executed: <command> (state 0→1: equipment start)` | Action run, with the transition that caused it: `state 0→1` start, `state 1→0` stop, `alarm 0→1` trigger, `alarm 1→0` alarm end. |
| `alarm 4 : condition no longer true, repetition stopped` | Its actions are no longer repeated. |
| `duplicate trigger ignored` | Jeedom reported the same change twice: the second one is ignored. |
| `no monitored command set, listener not created` | Equipment without a monitored command: set it. |

# Changelog

See [the list of changes](changelog.md).
