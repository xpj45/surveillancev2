# Changelog Surveillance Equipement V2

Les dates et heures sont celles de la publication (heure de Paris).

## 2026-12-27 14:10
- verrou par équipement avec relecture des heures et cumuls : une action lente ne bloque plus le cron ni les autres vérifications. Attente maximale réduite à 5 s en dernier recours.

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
