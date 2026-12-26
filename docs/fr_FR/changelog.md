# Changelog Surveillance Equipement V2

## Version courante
- Journal dédié : niveau debug forcé pour ce fichier uniquement, lien « Voir le log » masqué si la case est décochée.
- Logs de debug plus lisibles : rubriques entre crochets, libellés en français, séparateur à chaque vérification.
- Deux commandes action : « RAZ Durée Fonctionnement (alarmes 2 et 4) » et « RAZ Durée Inactivité (alarme 64) ».
- Option « Journal dédié » : un fichier de log propre à chaque équipement (case à cocher par équipement).
- Compatibilité Jeedom 4.4+ / PHP 8, plugin renommé `surveillancev2`.
- Alarme 64 (inactivité trop longue), durée définissable par jour.
- Fréquence de vérification des alarmes commune.
- Répétition de chaque alarme au choix, période commune.
- Actions filtrées par numéro d'alarme.
- Remise à zéro périodique des temps d'activité et d'inactivité.
- Boutons Configuration et Logs, logs de debug détaillés.
- Nouvelle présentation de l'écran de configuration.
