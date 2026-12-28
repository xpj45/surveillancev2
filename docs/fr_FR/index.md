# Plugin Surveillance Equipement V2 (id : surveillancev2)

# Description

Le plugin **Surveillance Equipement V2** surveille un équipement de la maison (télévision, chauffe-eau, lave-linge, congélateur…) à partir d'une commande Jeedom :

- une commande **logique** (état marche / arrêt) ;
- ou une commande **analogique** (puissance, température…), avec des seuils de marche et d'arrêt.

Il calcule le **temps d'activité**, la **durée d'inactivité** et le **nombre de cycles**, déclenche des **alarmes** (7 types, repérés par un code) et exécute des **actions** (allumer une lampe, envoyer une notification…) selon l'état ou l'alarme.

Cette version est la reprise du plugin *Surveillance Equipement* (ethalsurveillance) pour **Jeedom 4.4 et supérieur (PHP 8)**. Elle ajoute notamment :

- l'alarme d'**inactivité trop longue** (code 64) ;
- une **fréquence de vérification** commune à toutes les alarmes ;
- la **répétition** de chaque alarme au choix ;
- des actions **filtrées par numéro d'alarme** ;
- la **remise à zéro périodique** des temps d'activité et d'inactivité ;
- des **logs détaillés** pour comprendre chaque décision du plugin.

> **Important** — lors de l'installation depuis un fichier zip, l'**ID logique du plugin doit être exactement `surveillancev2`** (sinon Jeedom affiche « Plugin introuvable »). Après une mise à jour, faites **Ctrl+F5** pour recharger l'interface.

# Configuration

Après installation, activez le plugin puis rendez-vous dans **Plugins → Monitoring → Surveillance Equipement V2**. La page propose les boutons **Ajouter**, **Configuration** (page de configuration du plugin) et **Logs** (ouvre directement le log `surveillancev2`).

Chaque équipement possède trois onglets : **Equipement**, **Commandes** et **Actions**.

## Onglet Equipement

### Partie haute : l'équipement et la commande surveillée

| Champ | Rôle |
|---|---|
| Nom de l'équipement, Objet parent, Catégorie, Activer, Visible | Réglages Jeedom habituels. |
| Journal dédié | Case à cocher : l'équipement écrit dans **son propre fichier de log** (voir la section Logs) au lieu du log général. Le bouton **Voir le log** ouvre le log concerné. |
| Type de commande | **Logique** (état 0/1) ou **Analogique** (valeur numérique). |
| Commande équipement | Commande info à surveiller. Le bouton à droite ouvre le sélecteur de commandes ; on peut aussi saisir directement `#id#`. |
| Inverser (logique) | Inverse le sens de la commande (0 = en marche). |
| Compteur Général (analogique) | Pour une mesure cumulée (compteur général) : voir le log pour le détail du traitement. |
| Valeur surveillance inactive (analogique) | Seuil bas : à cette valeur ou en dessous, l'équipement est considéré à l'arrêt. |
| Délai valeur surveillance inactive (min) | La valeur doit rester sous le seuil bas pendant ce délai avant de passer à l'arrêt (évite les faux arrêts, par exemple un cycle de compresseur). |
| Valeur surveillance active (analogique) | Seuil haut : à cette valeur ou au-dessus, l'équipement est considéré en marche. |

**Équipement logique**

![equipement logique](../images/equipement-logique.png)

**Équipement analogique**

![equipement analogique](../images/equipement-analogique.png)

### Partie basse : les alarmes par jour

Les onglets **Défaut, Lundi … Dimanche** contiennent les réglages des alarmes. Un jour **vide** utilise la valeur de l'onglet **Défaut** ; il suffit donc de renseigner un jour pour lui donner un comportement particulier.

| Champ | Alarme (code) |
|---|---|
| Temps mini surveillance active (min) | **2** : l'équipement s'arrête avant ce temps de fonctionnement. Sert aussi à l'alarme **1** (pas démarré à l'heure prévue + temps mini). |
| Temps max surveillance active (min) | **4** : le temps de fonctionnement dépasse ce temps. |
| Durée d'inactivité max surveillance (min) | **64** : l'équipement est arrêté et la **durée d'inactivité cumulée** dépasse cette durée (voir « Durées cumulées »). |
| Heure prévue surveillance inactive (HHMM) | **8** : l'équipement n'est pas arrêté à l'heure prévue. |
| Heure prévue équipement en Marche (HHMM) | **16** : l'équipement n'est pas démarré à l'heure prévue. |
| Valeur compteur haut | **32** : le compteur de cycles atteint cette valeur. |

Une valeur **0 ou vide désactive** l'alarme concernée.

Dans l'onglet **Défaut**, une colonne **Répéter les alarmes** propose une **case par alarme** (sur la ligne de son champ) : **cochée**, les actions de l'alarme sont relancées à chaque période tant qu'elle est active ; **décochée**, elles ne s'exécutent qu'une fois. Ce réglage vaut pour tous les jours. L'alarme 1 a sa propre case à côté du champ « Heure de surveillance prévue » (mode Compteur Général).

### Colonne de droite : paramètres communs aux alarmes

| Champ | Rôle |
|---|---|
| Fréquence de vérification des alarmes (min) | Fréquence à laquelle les alarmes (1, 4, 8, 16 et 64) sont évaluées. Défaut : 5 min. Une alarme peut donc arriver jusqu'à cette durée après son seuil. |
| Répétition des alarmes (min) | Période de répétition, **identique pour toutes les alarmes** (les cases « Répéter » se trouvent dans l'onglet Défaut). Défaut : 15 min. |
| Remise à zéro tous les (jours, 0 = jamais) | Période de la remise à zéro automatique. |
| Remettre à zéro | Cases **Temps d'activité** et **Durée d'inactivité** : choisissent ce qui est remis à zéro. |

## Onglet Commandes

Le plugin crée automatiquement les commandes suivantes :

![commandes](../images/commandes.png)

Les commandes **info** peuvent être utilisées dans les scénarios, les widgets et l'historique ; les commandes **action** (compteur, remises à zéro) peuvent être lancées à la main ou depuis un scénario.

## Onglet Actions

Cet onglet définit ce que fait le plugin lorsque l'état ou l'alarme change.

![actions](../images/actions.png)

Chaque ligne comprend, de gauche à droite :

1. **Case Activer** : décochée, l'action est ignorée (le log l'indique).
2. **Type** : **Etat** (changement de marche/arrêt) ou **Alarme**.
3. **Inverser** : l'action s'exécute dans le sens opposé (voir ci-dessous).
4. **Codes d'alarme** (type Alarme uniquement) : liste de numéros (`4`, ou `4,64`). **Vide = toutes les alarmes.**
5. **Commande** à exécuter (boutons de sélection de commande et de mot-clé de scénario).
6. **Options** de la commande (message, titre, curseur…).

| Type | Inverser décoché | Inverser coché |
|---|---|---|
| Etat | l'équipement **passe en marche** | l'équipement **passe à l'arrêt** |
| Alarme | une alarme se **déclenche** | l'alarme **se termine** (remise à zéro) |

Règles pour les actions de type **Alarme** :

- Une action **filtrée** (codes renseignés) s'exécute dès que **l'un de ses codes** devient actif, même si une autre alarme était déjà en cours.
- Une action **sans filtre** s'exécute pour la **première** alarme (passage de « pas d'alarme » à « alarme »), et à chaque répétition.
- À la **fin d'alarme** (Inverser coché), une action filtrée ne s'exécute que si l'un de ses codes était actif.

# Fonctionnement

## Passage de l'état à « en marche »

- La commande **Etat** passe à 1, les commandes **Actif à** et **Compteur** (+1) sont mises à jour et le chronomètre de fonctionnement démarre.
- La **durée d'inactivité n'est pas remise à 0** : la période d'arrêt qui se termine est ajoutée au cumul, qui reste affiché (figé) pendant la marche. Seule la commande « RAZ Durée Inactivité » (ou la remise à zéro périodique) la remet à 0.
- Si une alarme était active, elle est **remise à zéro** : commandes Alarme et Code Alarme à 0, actions « fin d'alarme » exécutées, décomptes de répétition effacés.
- Le test de l'alarme 32 (compteur haut) est effectué.
- Les actions de type Etat (sens normal) sont exécutées.

## Passage de l'état à « arrêté »

- La commande **Etat** passe à 0, **Inactif à** est mise à jour, le **temps actif** est ajouté au **temps actif total**.
- Les alarmes **2** (arrêt avant le temps mini) et **4** (temps max dépassé) sont testées.
- Les actions de type Etat inversées sont exécutées.

## Vérification périodique des alarmes

Le plugin s'exécute chaque minute. Toutes les **N minutes** (fréquence de vérification) il teste :

1. alarme **1**, **4**, **8**, **16** et **64** ;
2. puis la **répétition** des alarmes actives dont la case « Répéter » est cochée.

Chaque minute, les commandes **Temps Actif**, **Temps Actif Total** et **Temps Inactif** sont aussi mises à jour.

## Codes d'alarme

La commande **Code Alarme** vaut la **somme** des codes actifs (ex. 68 = alarmes 4 et 64). La commande **Alarme** vaut 1 dès qu'au moins un code est actif.

![codes alarme](../images/codes-alarme.png)

## Répétition des alarmes

Pour chaque alarme dont la case est cochée, tant que son code reste actif, le plugin relance **toutes les actions d'alarme concernées** (filtrées sur ce code, ou sans filtre) à chaque période de « Répétition des alarmes ». La répétition s'arrête dès que la **condition de l'alarme n'est plus vraie** :

| Alarme | Répétée tant que… |
|---|---|
| 1 | l'équipement n'a toujours pas démarré |
| 2 | jamais répétée (événement ponctuel à l'arrêt) |
| 4 | l'équipement est en marche et le temps max est dépassé |
| 8 | l'équipement est en marche pendant la fenêtre d'arrêt prévu |
| 16 | l'équipement est arrêté pendant la fenêtre de marche prévue |
| 32 | le compteur est supérieur ou égal au seuil |
| 64 | l'équipement est arrêté et la durée d'inactivité cumulée dépasse le max |

Le code reste affiché dans « Code Alarme » jusqu'à la remise à zéro (redémarrage de l'équipement, remise à zéro automatique de l'inactivité ou commandes RAZ, dont « RAZ Alarmes »), mais ses actions ne sont plus relancées. Le log indique alors `condition plus vraie, répétition arrêtée`.

## Remise à zéro périodique

Si « Remise à zéro tous les » est supérieur à 0 et qu'au moins une case est cochée :

- le **décompte démarre** à la première vérification suivant l'enregistrement ;
- tous les N jours (périodes de 24 h, pas à minuit) :
  - **Temps d'activité** : le temps actif total repart de 0 (si l'équipement tourne, il repart de 0 et continue de croître) ; le temps de la marche en cours n'est pas modifié ;
  - **Durée d'inactivité** : le cumul repart de 0, **quel que soit l'état de l'équipement** (à l'arrêt, le comptage repart de maintenant), et le code d'alarme **64** est effacé.

## Durées cumulées

- **Durée d'inactivité** : elle **s'additionne** d'un arrêt à l'autre. À l'arrêt, elle augmente ; au redémarrage, la valeur est **conservée et figée** (elle n'est pas remise à 0) ; à l'arrêt suivant, elle repart de cette valeur. Elle ne revient à 0 que par la commande « RAZ Durée Inactivité » ou la remise à zéro périodique. Exemple : avec un max de 5 min, trois arrêts de 2 min déclenchent l'alarme **64** au troisième arrêt, sauf remise à zéro entre-temps.
- **Temps d'activité total** : il s'additionne de la même façon (marche après marche) jusqu'à « RAZ Tps Actif Total » ou la remise à zéro périodique.
- **Durée de fonctionnement en cours** (alarmes **2** et **4**) : elle reste calculée **par marche** et repart de 0 à chaque démarrage. Son fonctionnement n'a pas changé.

### Remise à zéro par une action

Ces commandes **action** peuvent être lancées à la main, depuis un scénario ou depuis l'onglet Actions. **Elles agissent toujours, quel que soit l'état de l'équipement** (en marche ou arrêté) :

| Commande | Effet |
|---|---|
| **RAZ Durée Fonctionnement (alarmes 2 et 4)** | La durée de fonctionnement en cours est remise à 0 et les codes **2** et **4** sont effacés (ils peuvent se redéclencher). En marche, la marche en cours repart de 0 ; à l'arrêt, la valeur conservée de la dernière marche est effacée. Le temps d'activité total n'est pas modifié. |
| **RAZ Durée Inactivité (alarme 64)** | La durée d'inactivité cumulée est remise à 0 et le code **64** est effacé. À l'arrêt, le comptage repart de maintenant ; en marche, la valeur reste à 0 jusqu'au prochain arrêt. |
| **RAZ Alarmes (code alarme)** | Remet à 0 le **code d'alarme** (valeur de « Code Alarme » et mémorisation interne des codes actifs), la commande **Alarme** et les cycles de répétition. La configuration de l'équipement n'est pas modifiée et **aucune action n'est lancée** (pas d'actions de « fin d'alarme »). Si la condition d'une alarme est toujours vraie, elle se redéclenche à la prochaine vérification. |
| **RAZ Tps Actif Total** / **RAZ Compteur** / **RAZ Tout** | Remises à zéro manuelles du temps d'activité total et du compteur. |

Chaque remise à zéro écrit une ligne `[RAZ]` dans le log. Enregistrez l'équipement une fois pour que les nouvelles commandes soient créées.

# Cas d'utilisation

## Surveiller la durée de fonctionnement de la télévision

- Type de commande **Logique** sur l'état de la prise ou de la TV.
- **Temps max** : 240 min → alarme 4 si la télévision reste allumée plus de 4 h.
- Action **Alarme**, codes `4`, notification sur téléphone ; cocher **Répéter 4** pour être relancé toutes les 15 min.

## Surveiller son chauffe-eau (mesure de puissance)

- Type **Analogique**, commande de puissance du chauffe-eau.
- **Valeur surveillance inactive** 10 W avec un **délai** de quelques minutes, **valeur active** 50 W.
- **Heure prévue surveillance inactive** (alarme 8) : le chauffe-eau doit être arrêté après les heures creuses.
- **Durée d'inactivité max** (alarme 64) : alerte si le chauffe-eau ne chauffe plus du tout depuis 24 h, avec **Répéter 64** coché.

## Compter les cycles d'un lave-linge

- Type **Analogique** sur la puissance de la prise, **délai** d'arrêt suffisant pour ne pas compter deux cycles lors des pauses.
- La commande **Compteur** donne le nombre de cycles ; **Valeur compteur haut** (alarme 32) prévient quand un lavage de nettoyage est nécessaire ; **RAZ Compteur** après l'entretien.

## Vérifier qu'un congélateur est toujours alimenté

- Surveillez sa prise en **analogique** ; une **durée d'inactivité max** de 12 h déclenche l'alarme 64, répétée toutes les 15 min jusqu'au retour du courant (l'équipement redémarre, l'alarme se termine automatiquement).

# Logs

Le plugin écrit dans le log **surveillancev2** (**Analyse → Logs → surveillancev2**, ou bouton **Logs** de la page du plugin). Pour voir le détail des décisions, passez le niveau de log du plugin en **Debug** (page Configuration du plugin → Logs et surveillance → niveau de log), puis relancez une vérification.

![logs](../images/logs.png)

## Langue des logs

Les messages du log suivent la **langue du système Jeedom** (Réglages → Système → Configuration → Interface) : en **anglais** si la langue du système est l'anglais (en_US), en **français** pour toute autre langue. La traduction se trouve dans `core/config/logs_en_US.json`.

Correspondance des rubriques entre crochets :

| Français | Anglais |
|---|---|
| `[VÉRIF]` | `[CHECK]` |
| `[ALARMES]` | `[ALARMS]` |
| `[CODE ALARME]` | `[ALARM CODE]` |
| `[FIN ALARME]` | `[ALARM END]` |
| `[TEMPS]` | `[TIME]` |
| `[LECTURE]` | `[READ]` |
| `[RAZ]` | `[RESET]` |
| `[CRON]`, `[ACTION]` | inchangées |

## Un journal par équipement (option « Journal dédié »)

Par défaut, tous les équipements écrivent dans le log général `surveillancev2`, et chaque ligne commence par le nom de l'équipement (la zone de recherche de la page des logs permet de filtrer).

En cochant **Journal dédié** dans l'onglet Equipement (bloc du haut) puis en sauvegardant :

- l'équipement écrit dans son **propre fichier**, nommé d'après son nom au moment de la sauvegarde (ex. `surveillancev2_lumiere_ext_av`) ;
- le nom du fichier **ne change plus** si vous renommez l'équipement ;
- le bouton **Voir le log** de l'équipement ouvre ce fichier (ou le log général si l'option est décochée) ;
- le fichier reprend le **niveau de log** réglé pour le plugin (Debug, Info…) ; si vous changez ce niveau, il est recopié à la prochaine exécution du plugin ;
- le fichier est supprimé quand l'équipement est supprimé.

Décocher l'option renvoie les messages vers le log général ; l'ancien fichier dédié reste visible dans la liste des logs jusqu'à sa suppression depuis la page des logs de Jeedom.

## Structure d'une ligne

`[date heure] NIVEAU  <nom de l'équipement> : <contexte> : <message>`

- **Niveau** : `DEBUG` (fonctionnement normal détaillé), `ERROR` (problème à traiter).
- **Contexte** : d'où vient la ligne (voir ci-dessous).

## Les contextes

| Contexte | Signification |
|---|---|
| `cron` | Passage de la minute : quelle commande est surveillée et si `checkequipement` est appelé directement. |
| `──────── Vérification démarrée (équipement id …, déclencheur : …)` | Le plugin se met au travail. `origine:"cron"` = déclenché par le passage de la minute (équipement analogique) ; sinon c'est le **listener** Jeedom qui l'a appelé suite à un changement de valeur de la commande surveillée. |
| `[VÉRIF]` | Analyse de la valeur lue : état courant et compteur, seuils, délai avant arrêt ; `changement d'état : démarrage` ou `arrêt` seulement quand l'état change réellement. |
| `[ALARMES]` | Évaluation périodique des alarmes (fréquence de vérification), tests, répétitions. |
| `[ACTION]` | Choix des actions à exécuter ou ignorées. |
| `[CODE ALARME]` / `[FIN ALARME]` | Activation d'un code d'alarme / remise à zéro des alarmes. |
| `[TEMPS]` | Durées calculées, avec leur nom et leur valeur en secondes : `[TEMPS] durée de fonctionnement en cours = 01:10:28 (4228 s)`, `temps d'activité total`, `durée d'inactivité`. |
| `[LECTURE]` | Lecture des commandes internes (etat, alarme…) ; une valeur « non initialisée » est remise à sa valeur par défaut. |
| `[RAZ]` | Remises à zéro (périodiques ou par commande). |

Chaque ligne commence par le nom de l'équipement, puis une rubrique entre crochets : [CRON] (passage de la minute), [VÉRIF] (lecture et analyse de la valeur), [ALARMES] (évaluation des alarmes), [CODE ALARME] et [FIN ALARME], [ACTION], [LECTURE], [TEMPS], [RAZ]. Une ligne `────────` marque le début de chaque vérification.

Journal dédié : si la case est cochée pour un équipement, son fichier de log est automatiquement en niveau debug (les autres logs du plugin gardent le niveau réglé dans la configuration du plugin). Le bouton « Voir le log » n'apparaît que si la case est cochée et l'équipement enregistré.

## Lire un test d'alarme

Chaque alarme testée produit une ligne `TEST …` listant **chaque condition** avec **OUI** ou **non**, puis le résultat :

```
[ALARMES] TEST alarme 4 (temps max dépassé) : temps de fct 36060 s >= temps max 36000 s = OUI ;
état=1 (marche) = OUI ; temps max(600 min) != 0 = OUI => DÉCLENCHÉ
```

L'alarme n'est déclenchée que si **toutes** les conditions sont à OUI. Il suffit de repérer le « non » pour comprendre pourquoi une alarme ne part pas.

## Lignes utiles à connaître

| Ligne | Explication |
|---|---|
| `prochaine vérification des alarmes dans 300 s (fréquence 5 min)` | Normal : les alarmes ne sont évaluées qu'à la fréquence réglée. |
| `valeur brute lue sur … -> '60' (type analogique)` | Valeur réellement lue sur la commande surveillée. |
| `état = 0 ; valeur lue = 60 ; seuil arrêt = 10 ; seuil marche = 50` | État actuel, valeur lue et seuils : 60 ≥ 50 → passage en marche. |
| `valeur 8 <= seuil arrêt 10 => début du délai avant arrêt (…)` / `délai avant arrêt annulé` | Délai de confirmation avant de déclarer l'arrêt. |
| `[CODE ALARME] code ajouté au code alarme : 4` | Le code 4 est ajouté au Code Alarme. |
| `[ACTION] recherche des actions de type->alarme sens->0 parmi 6 action(s)` | Début du choix des actions. |
| `action … ignorée (réservée aux alarmes 64, alarme courante 4)` | Le filtre « Codes d'alarme » de l'action ne correspond pas. |
| `action … ignorée (sans filtre : exécutée seulement à la première alarme)` | Une autre alarme était déjà active. |
| `action … ignorée (case « Activer » décochée)` | L'action est désactivée. |
| `[ACTION] exécutée : <commande> (état 0→1 : démarrage de l'équipement) options->{…}` | L'action a été lancée, avec la transition à l'origine : `état 0→1` démarrage, `état 1→0` arrêt, `alarme 0→1` déclenchement (avec le code), `alarme 1→0` fin d'alarme. La commande est affichée sous forme lisible avec son identifiant. |
| `alarme 4 : condition plus vraie, répétition arrêtée` | La condition de l'alarme a disparu : ses actions ne sont plus répétées. |
| `répétition de l'alarme 4 (période 15 min)` / `alarme 4 répétée dans 420 s` | Répétition effectuée / temps restant avant la prochaine. |
| `[RAZ] périodique …` | Remise à zéro automatique (ou initialisation du décompte). |
| `[RAZ] durée d'inactivité remise à 0 (…)` / `[RAZ] code d'alarme remis à 0 (…)` | Remise à zéro par commande action, avec l'état de l'équipement et l'ancien code d'alarme. |
| `[ALARMES] code d'alarme 64 effacé` | Fin de l'alarme 64 après remise à zéro de l'inactivité. |
| `déclenchement en double ignoré (valeur …)` | Jeedom a signalé deux fois le même changement de valeur : le second est ignoré. |
| `listener en double supprimé, id = …` | Nettoyage d'un listener en trop pour cet équipement. |
| `aucune commande surveillée renseignée, listener non créé` | Équipement enregistré sans commande surveillée : renseignez la commande. |

# Changelog

Voir [la liste des modifications](changelog.md).
