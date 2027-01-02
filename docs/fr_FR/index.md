# Plugin Surveillance Equipement V2 (id : surveillancev2)

# Description

Le plugin surveille un équipement de la maison (télévision, chauffe-eau, lave-linge, congélateur…) à partir d'une commande Jeedom :

- une commande **logique** (marche / arrêt) ;
- ou une commande **analogique** (puissance, température…) avec des seuils de marche et d'arrêt.

Il calcule le **temps d'activité**, la **durée d'inactivité** et le **nombre de cycles**, déclenche des **alarmes** (7 types, repérés par un code) et exécute des **actions** (allumer une lampe, envoyer une notification…) selon l'état ou l'alarme.

Cette version reprend le plugin *Surveillance Equipement* (ethalsurveillance) initialement développé par le projet NextDom. Le projet semble abandonné.

# Configuration

Chaque équipement a trois onglets : **Equipement**, **Commandes** et **Actions**.

## Onglet Equipement

### La commande surveillée

| Champ | Rôle |
|---|---|
| Journal dédié | L'équipement écrit dans **son propre fichier de log** (voir « Logs »). Le bouton **Voir le log** l'ouvre. |
| Type de commande | **Logique** (0/1) ou **Analogique** (valeur numérique). |
| Commande équipement | Commande info à surveiller (bouton de sélection, ou saisie de `#id#`). |
| Inverser (logique) | Inverse le sens de la commande (0 = en marche). |
| Compteur Général (analogique) | À cocher si la commande surveillée est un compteur cumulé. |
| Valeur surveillance inactive | Seuil bas : à cette valeur ou en dessous, l'équipement est à l'arrêt. |
| Délai valeur surveillance inactive (min) | La valeur doit rester sous le seuil bas pendant ce délai avant de déclarer l'arrêt (évite les faux arrêts). |
| Valeur surveillance active | Seuil haut : à cette valeur ou au-dessus, l'équipement est en marche. |

![equipement logique](../images/equipement-logique.png)

![equipement analogique](../images/equipement-analogique.png)

### Les alarmes par jour

Les onglets **Défaut, Lundi … Dimanche** règlent les alarmes. Un jour **vide** reprend la valeur de l'onglet **Défaut**. Une valeur **0 ou vide désactive** l'alarme.

| Champ | Alarme | Se déclenche quand… |
|---|---|---|
| Temps mini surveillance active (min) | **2** | l'équipement s'arrête avant ce temps de marche. Sert aussi à l'alarme **1** (non démarré à l'heure prévue + temps mini). |
| Temps max surveillance active (min) | **4** | le temps de marche dépasse cette durée. |
| Durée d'inactivité max (min) | **64** | l'**inactivité cumulée** dépasse cette durée (voir « Durées cumulées »). |
| Heure prévue surveillance inactive (HHMM) | **8** | l'équipement n'est pas arrêté à l'heure prévue. |
| Heure prévue équipement en Marche (HHMM) | **16** | l'équipement n'est pas démarré à l'heure prévue. |
| Valeur compteur haut | **32** | le compteur de cycles atteint cette valeur. |

Dans l'onglet **Défaut**, la colonne **Répéter les alarmes** donne une case par alarme : cochée, les actions de l'alarme sont relancées à chaque période tant qu'elle est active ; décochée, elles ne s'exécutent qu'une fois. Ce réglage vaut pour tous les jours.

### Réglages communs (colonne de droite)

| Champ | Rôle |
|---|---|
| Fréquence de vérification des alarmes (min) | Les alarmes 1, 4, 8, 16 et 64 sont évaluées à cette fréquence (défaut : 5 min). |
| Répétition des alarmes (min) | Période de répétition, la même pour toutes les alarmes (défaut : 15 min). |
| Remise à zéro tous les (jours, 0 = jamais) | Période de la remise à zéro automatique. |
| Remettre à zéro | Cases **Temps d'activité**, **Durée d'inactivité** et **Compteur** : ce qui est remis à zéro. |

## Onglet Commandes

Le plugin crée les commandes suivantes. La colonne **État** affiche la valeur actuelle de chaque commande info, rafraîchie automatiquement.

![commandes](../images/commandes.png)

| Commande | Rôle |
|---|---|
| Alarme / Code Alarme | 1 dès qu'une alarme est active / somme des codes actifs (ex. 68 = alarmes 4 et 64). |
| Temps Actif, Temps Actif Total, Temps Inactif | Durées en secondes (et en H:M:S). |
| Actif à / Inactif à | Heure du dernier démarrage / du dernier arrêt. |
| Etat | 1 en marche, 0 à l'arrêt. |
| Compteur, Compteur +, Compteur - | Nombre de démarrages et correction manuelle. |
| Alarmes on/off | Curseur du dashboard (0 = OFF, 1 = ON) : voir « Interrupteur des alarmes ». |
| RAZ … | Remises à zéro (voir « Remises à zéro »). |

Les commandes **info** s'utilisent dans les scénarios, widgets et historiques ; les commandes **action** se lancent à la main ou depuis un scénario.

## Onglet Actions

Cet onglet définit ce que fait le plugin quand l'état ou l'alarme change.

![actions](../images/actions.png)

Chaque ligne comprend : la case **Activer**, le **Type** (**Etat** ou **Alarme**), la case **Inverser**, les **codes d'alarme** (type Alarme : `4` ou `4,64` ; vide = toutes les alarmes), la **commande** à exécuter et ses **options**.

| Type | Inverser décoché | Inverser coché |
|---|---|---|
| Etat | l'équipement **passe en marche** | l'équipement **passe à l'arrêt** |
| Alarme | une alarme **se déclenche** | l'alarme **se termine** |

Pour le type **Alarme** :

- une action **avec codes** s'exécute dès que l'un de ses codes devient actif, même si une autre alarme est déjà en cours ;
- une action **sans code** s'exécute à la **première** alarme, puis à chaque répétition ;
- à la **fin d'alarme**, une action avec codes ne s'exécute que si l'un de ses codes était actif.

# Fonctionnement

## Quand l'équipement démarre

- **Etat** passe à 1, **Actif à** est mis à jour, **Compteur** augmente de 1 et le chronomètre de marche démarre.
- La **durée d'inactivité n'est pas remise à 0** : la période d'arrêt qui se termine est ajoutée au cumul, qui reste affiché jusqu'au prochain arrêt.
- Si une alarme était active, elle est **remise à zéro** et les actions de fin d'alarme s'exécutent.
- L'alarme 32 (compteur haut) est testée, puis les actions de type Etat s'exécutent.

## Quand l'équipement s'arrête

- **Etat** passe à 0, **Inactif à** est mis à jour et le temps de la marche est ajouté au **temps actif total**.
- Les alarmes **2** (arrêt avant le temps mini) et **4** (temps max dépassé) sont testées, puis les actions Etat « arrêt » s'exécutent.

## Vérification périodique

Le plugin s'exécute chaque minute et met à jour les durées affichées. Toutes les **N minutes** (fréquence de vérification), il teste les alarmes **1, 4, 8, 16 et 64**, puis relance les alarmes actives dont la case « Répéter » est cochée.

## Codes d'alarme et répétition

**Code Alarme** est la somme des codes actifs (ex. 68 = 4 + 64). Il reste affiché jusqu'à une remise à zéro (redémarrage de l'équipement, remise à zéro périodique ou commandes RAZ).

![codes alarme](../images/codes-alarme.png)

Une alarme dont la case « Répéter » est cochée relance ses actions à chaque période, **tant que sa condition reste vraie** :

| Alarme | Répétée tant que… |
|---|---|
| 1 | l'équipement n'a toujours pas démarré |
| 2 | jamais répétée |
| 4 | l'équipement est en marche et le temps max est dépassé |
| 8 | l'équipement est en marche pendant la fenêtre d'arrêt prévu |
| 16 | l'équipement est arrêté pendant la fenêtre de marche prévue |
| 32 | le compteur est supérieur ou égal au seuil |
| 64 | l'équipement est arrêté et l'inactivité cumulée dépasse le max |

Quand la condition n'est plus vraie, le code reste affiché mais ses actions ne sont plus relancées.

## Durées cumulées

- **Durée d'inactivité** : elle s'ajoute d'un arrêt à l'autre. Elle est figée pendant la marche et repart de sa valeur au prochain arrêt. Exemple : avec un max de 5 min, trois arrêts de 2 min déclenchent l'alarme **64** au troisième, sauf remise à zéro entre-temps.
- **Temps actif total** : il s'additionne de la même façon, marche après marche.
- **Temps de fonctionnement en cours** (alarmes **2** et **4**) : calculé **par marche**, il repart de 0 à chaque démarrage.

## Remises à zéro

Les commandes **action** suivantes agissent **quel que soit l'état de l'équipement** :

| Commande | Effet |
|---|---|
| **RAZ Durée Fonctionnement (alarmes 2 et 4)** | Remet à 0 la durée de fonctionnement en cours et efface les codes **2** et **4**. Le temps actif total n'est pas modifié. |
| **RAZ Durée Inactivité (alarme 64)** | Remet à 0 l'inactivité cumulée et efface le code **64**. À l'arrêt, le comptage repart de maintenant. |
| **RAZ Alarmes** | Remet à 0 le code d'alarme, la commande Alarme et les répétitions, sans lancer d'action de fin d'alarme et sans toucher à la configuration. Une alarme dont la condition est toujours vraie se redéclenche à la vérification suivante. |
| **RAZ Tps Actif Total** | Remet à 0 le temps actif total **et** la durée de fonctionnement en cours (Temps Actif), et efface les codes **2** et **4**. Si l'équipement est en marche, la marche en cours repart de 0. |
| **RAZ Compteur** | Remet le compteur à 0 et efface le code **32** (compteur haut). |
| **RAZ Tout** | Fait la même chose que RAZ Tps Actif Total et remet aussi le compteur à 0. |

## Interrupteur des alarmes

Le widget **Alarmes on/off** du dashboard (image ON / OFF, un clic bascule) active ou désactive l'évaluation des alarmes (valeur par défaut : ON).

- **OFF** : plus aucune alarme n'est évaluée ni répétée, et les alarmes actives sont remises à 0 (sans action de fin d'alarme).
- **ON** : les alarmes sont de nouveau évaluées à la prochaine vérification.
- Les actions de type **état** (démarrage / arrêt), les durées, le compteur et les commandes RAZ ne sont **pas** concernés.
- Sur un équipement existant, enregistrez-le une fois pour créer les nouvelles commandes.

**Remise à zéro périodique** : si « Remise à zéro tous les » est supérieur à 0 et qu'une case est cochée, le plugin remet à 0 le **temps actif total**, l'**inactivité cumulée** (avec effacement du code 64) et/ou le **compteur** tous les N jours (périodes de 24 h, pas à minuit). Le décompte démarre à la première vérification suivant l'enregistrement.

# Exemples

- **Télévision** : type Logique, **Temps max** 240 min → alarme 4 si elle reste allumée plus de 4 h. Action Alarme `4` avec notification, case **Répéter 4** cochée pour être relancé toutes les 15 min.
- **Chauffe-eau** : type Analogique sur la puissance, seuil inactif 10 W (avec un délai de quelques minutes), seuil actif 50 W. **Heure prévue surveillance inactive** (alarme 8) pour vérifier l'arrêt après les heures creuses.
- **Lave-linge** : type Analogique, délai d'arrêt assez long pour ne pas compter deux cycles lors des pauses. **Valeur compteur haut** (alarme 32) prévient quand un lavage d'entretien est nécessaire ; **RAZ Compteur** après l'entretien.
- **Congélateur** : surveillé en analogique, **durée d'inactivité max** de 12 h (alarme 64), répétée toutes les 15 min jusqu'au retour du courant.

# Logs

Le plugin écrit dans le log **surveillancev2** (**Analyse → Logs**, ou bouton **Logs** de la page du plugin). Pour voir le détail des décisions, passez le niveau de log du plugin en **Debug** (Configuration du plugin → Logs et surveillance), puis relancez une vérification.

![logs](../images/logs.png)

## Journal dédié

Par défaut, tous les équipements écrivent dans le log `surveillancev2` (chaque ligne commence par le nom de l'équipement). Si vous cochez **Journal dédié** puis sauvegardez :

- l'équipement écrit dans son **propre fichier** (ex. `surveillancev2_lumiere_ext_av`), nommé d'après son nom au moment de la sauvegarde et qui ne change plus ensuite ;
- ce fichier est automatiquement en niveau **debug** ;
- le bouton **Voir le log** l'ouvre ; décocher l'option renvoie les messages vers le log général ;
- le fichier est supprimé avec l'équipement.

## Lire le log

Une ligne se présente ainsi : `[date heure] NIVEAU  <équipement> : [RUBRIQUE] message`. Le niveau est `DEBUG` (fonctionnement normal) ou `ERROR` (problème à traiter). Une ligne `────────` marque le début de chaque vérification.

| Rubrique | Contenu |
|---|---|
| `[CRON]` | Passage de la minute. |
| `[VÉRIF]` | Valeur lue, seuils, état courant, délai avant arrêt, changement d'état. |
| `[ALARMES]` | Évaluation périodique des alarmes, tests et répétitions. |
| `[ACTION]` | Actions exécutées ou ignorées. |
| `[CODE ALARME]` / `[FIN ALARME]` | Ajout d'un code d'alarme / remise à zéro des alarmes. |
| `[TEMPS]` | Durées calculées, en secondes : `[TEMPS] durée d'inactivité = 00:11:00 (660 s)`. |
| `[LECTURE]` | Lecture des commandes internes. |
| `[RAZ]` | Remises à zéro, périodiques ou par commande. |

Chaque alarme testée produit une ligne `TEST …` qui liste **chaque condition** avec **OUI** ou **non**. L'alarme ne se déclenche que si **toutes** les conditions sont à OUI ; repérez le « non » pour comprendre pourquoi une alarme ne part pas :

```
[ALARMES] TEST alarme 4 (temps max dépassé) : temps de fct 36060 s >= temps max 36000 s = OUI ;
état=1 (marche) = OUI ; temps max(600 min) != 0 = OUI => DÉCLENCHÉ
```

Lignes utiles :

| Ligne | Explication |
|---|---|
| `prochaine vérification des alarmes dans 300 s` | Normal : les alarmes ne sont évaluées qu'à la fréquence réglée. |
| `valeur 8 <= seuil arrêt 10 => début du délai avant arrêt` | Délai de confirmation avant de déclarer l'arrêt. |
| `action … ignorée (réservée aux alarmes 64, alarme courante 4)` | Le filtre « Codes d'alarme » ne correspond pas. |
| `action … ignorée (sans filtre : exécutée seulement à la première alarme)` | Une autre alarme était déjà active. |
| `action … ignorée (case « Activer » décochée)` | L'action est désactivée. |
| `[ACTION] exécutée : <commande> (état 0→1 : démarrage de l'équipement)` | Action lancée, avec la transition d'origine : `état 0→1` démarrage, `état 1→0` arrêt, `alarme 0→1` déclenchement, `alarme 1→0` fin d'alarme. |
| `alarme 4 : condition plus vraie, répétition arrêtée` | Ses actions ne sont plus répétées. |
| `déclenchement en double ignoré` | Jeedom a signalé deux fois le même changement : le second est ignoré. |
| `aucune commande surveillée renseignée, listener non créé` | Équipement sans commande surveillée : renseignez-la. |

# Changelog

Voir [la liste des modifications](changelog.md).
