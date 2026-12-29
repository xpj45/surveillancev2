# Changelog Surveillance Equipement V2

Les dates et heures sont celles de la publication (heure de Paris).

## 2026-12-28 12:30
- Logs traduits : en **anglais** si la langue du système Jeedom est l'anglais, en français sinon (dictionnaire `core/config/logs_en_US.json`). Les rubriques entre crochets sont traduites en anglais (voir la documentation).
- Documentation en anglais (`docs/en_US`).
- Interface traduite en anglais (`core/i18n/en_US.json` complété : écrans équipement et panel, onglet Actions, messages d'erreur). Les noms des commandes sont traduits à la création d'un équipement ; les équipements existants gardent leurs noms.

## 2026-12-27 22:00
- Log : la ligne « changement d'état » n'est plus écrite à chaque vérification. Elle n'apparaît que lors d'un vrai changement (`changement d'état : démarrage` / `arrêt`) ; chaque vérification affiche seulement `état courant = … ; compteur = …`, et la ligne en double sur le délai avant arrêt est supprimée.
- Log : la ligne de commande action est désormais `<équipement> : [ACTION] commande exécutée : <commande>`, comme les autres.

## 2026-12-27 19:30
- Nouvelle commande action « RAZ Alarmes (code alarme) » : remet à 0 le code d'alarme, la commande Alarme et les répétitions, quel que soit l'état de l'équipement, sans lancer d'actions et sans toucher à la configuration.
- Durée d'inactivité **cumulée** : elle n'est plus remise à 0 au démarrage ; la valeur est conservée (figée) pendant la marche et repart de cette valeur à l'arrêt suivant. Seule « RAZ Durée Inactivité » (ou la remise à zéro périodique) la remet à 0. L'alarme 64 compare donc le cumul au maximum. Les alarmes 2 et 4 et la durée de fonctionnement par marche sont inchangées.
- Les commandes « RAZ Durée Fonctionnement » et « RAZ Durée Inactivité » agissent désormais quel que soit l'état de l'équipement (plus de « ignorée »).
- Log des actions plus clair : `[ACTION] exécutée : <commande lisible> (état 0→1 : démarrage …) options->…` à la place de `type->etat/etat Sens->0/0` ; la ligne « action en préparation » est supprimée.
- Documentation : sections « Erreurs » et « FAQ » supprimées ; ajout des durées cumulées et de « RAZ Alarmes ».

## 2026-12-27 15:20
- `info.json` aligné sur le modèle officiel Jeedom : version du plugin (2026.12.27), licence GPL-3.0, description par langue, liens documentation et changelog.

## 2026-12-27 14:10
- Le verrou par équipement est libéré pendant l'exécution des actions (qui peuvent être lentes) et repris ensuite, avec relecture des heures et cumuls : une action lente ne bloque plus le cron ni les autres vérifications. Attente maximale réduite à 5 s en dernier recours.

## 2026-12-27 13:50
- Correction : le verrou par équipement n'attend plus indéfiniment (8 s maximum), ce qui pouvait bloquer le cron et provoquer l'erreur « MySQL server has gone away ».

## 2026-12-27 13:30
- Correction : à l'arrêt de l'équipement, la durée d'inactivité affichée pouvait être calculée depuis l'arrêt précédent (ex. 14 h au lieu de 0) pendant une minute. Le cron recharge maintenant l'équipement après la vérification.
- Le cron des alarmes et les commandes (RAZ, compteur +/-) sont aussi protégés par le verrou par équipement : plus de modifications simultanées qui s'écrasent.

## 2026-12-26 22:20
- Tuile : les durées d'inactivité sont placées sous les durées d'activité, et les boutons RAZ sont regroupés en bas. L'ordre est aussi appliqué aux équipements existants à leur prochain enregistrement.

## 2026-12-26 21:40
- La répétition d'une alarme s'arrête dès que sa condition n'est plus vraie (alarme 2 jamais répétée).
- Correction : une vérification n'est plus exécutée deux fois à chaque changement de valeur (verrou par équipement, déclenchement en double ignoré, listeners en double supprimés).
- Correction : les enregistrements internes (états, compteurs) ne relancent plus la création des commandes et du listener.
- Logs : les durées sont nommées (rubrique [TEMPS]) et indiquées en secondes.

## 2026-12-26 17:16
- Journal dédié : niveau debug forcé pour ce fichier uniquement, lien « Voir le log » masqué si la case est décochée.
- Logs de debug plus lisibles : rubriques entre crochets, libellés en français, séparateur à chaque vérification.

## 2026-12-26 16:02
- Deux commandes action : « RAZ Durée Fonctionnement (alarmes 2 et 4) » et « RAZ Durée Inactivité (alarme 64) ».

## 2026-12-26 09:16
- Option « Journal dédié » : un fichier de log propre à chaque équipement (case à cocher par équipement).

## 2026-11-16 22:16
- Mise à jour des logs de debug.

## 2026-11-15 21:58
- Première version : compatibilité Jeedom 4.4+ / PHP 8, plugin renommé `surveillancev2`.
- Alarme 64 (inactivité trop longue), durée définissable par jour.
- Fréquence de vérification des alarmes commune.
- Répétition de chaque alarme au choix, période commune.
- Actions filtrées par numéro d'alarme.
- Remise à zéro périodique des temps d'activité et d'inactivité.
- Boutons Configuration et Logs, logs de debug détaillés.
- Nouvelle présentation de l'écran de configuration.
