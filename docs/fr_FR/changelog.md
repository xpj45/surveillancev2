# Changelog Surveillance Equipement V2

Les dates et heures sont celles de la publication (heure de Paris).

## 2027-01-01 12:00
- **RAZ Tps Actif Total** et **RAZ Tout** remettent aussi à 0 le Temps Actif (marche en cours) et effacent les alarmes 2 et 4, quel que soit l'état.
- Onglet Commandes : nouvelle colonne **État** (valeur actuelle, rafraîchie automatiquement).
- Onglet Commandes : case **Historiser** aussi pour la commande Etat (décochée par défaut).
- RAZ périodique : nouvelle case **Compteur**. Toute remise à 0 du compteur (manuelle, RAZ Tout, périodique) efface aussi l'alarme 32.
- Colonne État : la valeur passe en vert quelques secondes quand elle change.
- Curseur Alarmes on/off limité à 0 ou 1 et remplacé par un widget du plugin à deux boutons ON / OFF (un clic bascule).
- Nouveau curseur **Alarmes on/off** sur le dashboard : OFF = alarmes non évaluées et remises à 0 ; les actions d'état ne sont pas impactées. Enregistrer les équipements existants une fois pour créer les commandes.

## 2026-12-29 10:45
- Documentation simplifiée 
- Logs traduits : en **anglais** si la langue du système Jeedom est l'anglais, 
- Documentation en anglais (`docs/en_US`).
- Interface traduite en anglais (`core/i18n/en_US.json` . Les noms des commandes sont traduits à la création d'un équipement ; les équipements existants gardent leurs noms.


## 2026-12-27 19:30
- Nouvelle commande action « RAZ Alarmes » : remet à 0 le code d'alarme, la commande Alarme et les répétitions, quel que soit l'état de l'équipement, sans lancer d'actions et sans toucher à la configuration.
- Durée d'inactivité **cumulée** : elle n'est plus remise à 0 au démarrage ; la valeur est conservée (figée) pendant la marche et repart de cette valeur à l'arrêt suivant. Seule « RAZ Durée Inactivité » (ou la remise à zéro périodique) la remet à 0. L'alarme 64 compare donc le cumul au maximum. Les alarmes 2 et 4 et la durée de fonctionnement par marche sont inchangées.
- Les commandes « RAZ Durée Fonctionnement » et « RAZ Durée Inactivité » agissent désormais quel que soit l'état de l'équipement (plus de « ignorée »).
- Log des actions plus clair  (état 0→1 : démarrage …) 


## 2026-12-27 15:20
- `info.json` aligné sur le modèle officiel Jeedom : version du plugin (2026.12.27)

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
