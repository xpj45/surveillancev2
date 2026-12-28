# Plugin surveillancev2 pour Jeedom

<img src="plugin_info/surveillancev2_icon.png" align="right" height="160" width="150">

Plugin de surveillance d'un équipement (commande logique ou analogique) : temps d'activité, durée d'inactivité, compteur de cycles, alarmes et actions associées. Compatible Jeedom 4.6.

Documentation complète : [docs/fr_FR/index.md](docs/fr_FR/index.md)
Historique des versions : [docs/fr_FR/changelog.md](docs/fr_FR/changelog.md)

English documentation: [docs/en_US/index.md](docs/en_US/index.md) — changelog: [docs/en_US/changelog.md](docs/en_US/changelog.md)

<img src="docs/images/equipement-analogique.png"/>
<img src="docs/images/actions.png"/>

Codes d'alarme (le code d'alarme est la somme des codes actifs) :

| Code | Alarme |
|------|--------|
| 1 | Pas démarré à l'heure prévue + temps mini |
| 2 | Arrêt avant le temps mini de fonctionnement |
| 4 | Temps maxi de fonctionnement dépassé |
| 8 | Arrêt prévu non respecté |
| 16 | Marche prévue non respectée |
| 32 | Compteur haut |
| 64 | Inactivité trop longue |

Réglages communs, dans l'équipement : fréquence de vérification des alarmes, répétition des alarmes (une case par alarme, période commune), remise à zéro périodique des temps d'activité et d'inactivité, journal dédié par équipement.
