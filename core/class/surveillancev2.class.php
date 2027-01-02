<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

/* * ***************************Includes********************************* */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

class surveillancev2 extends eqLogic
{
    /*
     * Fonction exécutée automatiquement toutes les minutes par Jeedom */
    public static function cron()
    {
        foreach (eqLogic::byType('surveillancev2', true) as $eq) {
            $equipementType      = '';
            $etat                = $eq->ethGetValue('etat');
            $pGeneral            = $eq->getConfiguration('general', '');
            $configCmdEquipement = $eq->getConfiguration('cmdequipement', '');

            $cmdEquipement = self::ethGetCmd($configCmdEquipement);
            if (is_object($cmdEquipement)) {
                if ($cmdEquipement->getSubType() === 'numeric') {
                    $equipementType = 'numeric';
                } elseif ($cmdEquipement->getSubType() === 'binary') {
                    $equipementType = 'binary';
                }
            }
            $_option = array('equipement_id' => $eq->getId());

            surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [CRON] commande surveillée->' . $configCmdEquipement
                . ' type->' . ($equipementType !== '' ? $equipementType : 'inconnu/introuvable')
                . ' valeur->' . (is_object($cmdEquipement) ? var_export($cmdEquipement->execCmd(), true) : 'n/a')
                . ' etat plugin->' . $etat . ' compteur général->' . ($pGeneral == '1' ? 'oui' : 'non'));

            if ($equipementType === 'numeric' && $pGeneral != '1') {
                /* Filet de sécurité : la mesure est aussi vérifiée chaque minute, même si le listener ne se déclenche pas */
                surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [CRON] mesure numérique => appel checkequipement');
                self::checkequipement(array('equipement_id' => $eq->getId(), 'origine' => 'cron'));
            } else {
                surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [CRON] checkequipement non appelé par le cron (réservé à : commande numérique + pas de compteur général ; sinon traité sur changement de valeur de la commande)');
            }

            /* temps de fonctionnement / d'inactivité et alarmes périodiques (selon la fréquence de vérification) */
            try {
                /* verrou + rechargement : checkequipement() travaille sur sa propre copie de l'équipement et
                   enregistre l'heure d'arrêt, l'heure de démarrage et le cumul ; la copie du cron serait périmée
                   (ex. durée d'inactivité calculée depuis l'arrêt précédent) et pourrait réenregistrer ces valeurs. */
                if (self::ethVerrou($eq->getId(), true)) {
                    try {
                        $eqFrais = surveillancev2::byId($eq->getId());
                        if (is_object($eqFrais)) {
                            $eq = $eqFrais;
                        }
                        self::ethCheckAlarmes($eq);
                    } finally {
                        self::ethVerrou($eq->getId(), false);
                    }
                } else {
                    surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [ALARMES] équipement occupé par un autre traitement (plus de 5 s), contrôle repoussé à la minute suivante');
                }
            } catch (\Throwable $e) {
                surveillancev2::ethLog(self::ethLogName($eq), 'error', $eq->getName() . ' : ethCheckAlarmes : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
            }
        }
    }

    /**
     * Vérification périodique des alarmes (1, 4, 8, 16 et 64), appelée chaque minute par cron().
     * Les mises à jour des temps (fonctionnement / inactivité) sont faites à chaque appel ;
     * les tests d'alarme ne sont exécutés que toutes les "frequenceverif" minutes (défaut 5).
     */
    /*
     * Remise à zéro périodique : tous les N jours, remet à zéro le temps d'activité total,
     * la durée d'inactivité et/ou le compteur selon les cases cochées dans la configuration.
     */
    private static function ethRazPeriodique($surveillancev2, $currentTime)
    {
        $jours = (int) self::ethNum($surveillancev2->getConfiguration('razjours', 0));
        $razAct = (int) self::ethNum($surveillancev2->getConfiguration('razactivite', 0));
        $razInact = (int) self::ethNum($surveillancev2->getConfiguration('razinactivite', 0));
        $razCompteur = (int) self::ethNum($surveillancev2->getConfiguration('razcompteur', 0));
        if ($jours <= 0 || ($razAct != 1 && $razInact != 1 && $razCompteur != 1)) {
            return;
        }
        $last = (int) self::ethNum($surveillancev2->getConfiguration('lastrazperiodique', 0));
        if ($last <= 0) {
            /* première exécution : le décompte des jours commence maintenant */
            $surveillancev2->setConfiguration('lastrazperiodique', $currentTime);
            self::ethSaveInterne($surveillancev2);
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [RAZ] périodique initialisée, prochaine dans ' . $jours . ' jour(s)');
            return;
        }
        if (($currentTime - $last) < $jours * 86400) {
            return;
        }
        $etat = $surveillancev2->ethGetValue('etat');
        if ($razAct == 1) {
            $enCours = ($etat == 1) ? ($currentTime - (int) self::ethNum($surveillancev2->getConfiguration('startedtime', 0))) : 0;
            /* si l'équipement tourne, on compense la période en cours pour que le total reparte de 0 */
            $surveillancev2->setConfiguration('previoustpsfct', -$enCours);
            $surveillancev2->checkAndUpdateCmd('tempsfcttotal', 0);
            $surveillancev2->checkAndUpdateCmd('tempsfcttotal_hms', '-');
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [RAZ] périodique du temps d\'activité total');
        }
        if ($razInact == 1) {
            self::ethRazInactivite($surveillancev2, $currentTime);
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [RAZ] périodique de la durée d\'inactivité');
        }
        if ($razCompteur == 1) {
            self::ethRazCompteur($surveillancev2);
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [RAZ] périodique du compteur');
        }
        $surveillancev2->setConfiguration('lastrazperiodique', $currentTime);
        self::ethSaveInterne($surveillancev2);
    }

    private static function ethCheckAlarmes($surveillancev2)
    {
        $currentTime = time();

        /* remise à zéro périodique des temps d'activité / d'inactivité */
        self::ethRazPeriodique($surveillancev2, $currentTime);

        $etat                 = $surveillancev2->ethGetValue('etat');
        $alarme               = $surveillancev2->ethGetValue('alarme');
        $currentTempsFct      = $currentTime - self::ethNum($surveillancev2->getConfiguration('startedtime', 0));
        $currentTempsFctTotal = self::ethNum($surveillancev2->getConfiguration('previoustpsfct', 0)) + $currentTempsFct;

        /* mise à jour des commandes de mesure de temps si l'équipement est actif */
        if ($etat == 1) {
            $surveillancev2->checkAndUpdateCmd('tempsfct', $currentTempsFct);
            $surveillancev2->checkAndUpdateCmd('tempsfct_hms', $surveillancev2->ethFormatTpsFct($currentTempsFct, 'durée de fonctionnement en cours'));
            $surveillancev2->checkAndUpdateCmd('tempsfcttotal', $currentTempsFctTotal);
            $surveillancev2->checkAndUpdateCmd('tempsfcttotal_hms', $surveillancev2->ethFormatTpsFct($currentTempsFctTotal, 'temps d\'activité total'));
        }

        /* durée d'inactivité = temps écoulé depuis le dernier arrêt */
        $stopRef = self::ethNum($surveillancev2->getConfiguration('stoppedtime', 0));
        if ($etat == 0 && $stopRef <= 0) {
            /* aucun arrêt connu (équipement jamais démarré) : le comptage commence maintenant */
            $stopRef = $currentTime;
            $surveillancev2->setConfiguration('stoppedtime', $stopRef);
            self::ethSaveInterne($surveillancev2);
        }
        /* cumul conservé + période d'arrêt en cours ; à l'arrêt seul le cumul reste affiché (figé) */
        $dureeInactif = self::ethNum($surveillancev2->getConfiguration('previousinactif', 0)) + (($etat == 0 && $stopRef > 0) ? max(0, $currentTime - $stopRef) : 0);
        $surveillancev2->checkAndUpdateCmd('tempsinactif', $dureeInactif);
        $surveillancev2->checkAndUpdateCmd('tempsinactif_hms', $surveillancev2->ethFormatTpsFct($dureeInactif, 'durée d\'inactivité'));

        /* fréquence de vérification des alarmes */
        $frequence = max(1, (int) self::ethNum($surveillancev2->getConfiguration('frequenceverif', 5), 5));
        $keyCheck  = 'surveillancev2::lastalarmcheck::' . $surveillancev2->getId();
        $lastCheck = (int) cache::byKey($keyCheck)->getValue(0);
        if ($lastCheck > 0 && ($currentTime - $lastCheck) < ($frequence * 60 - 20)) {
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] prochaine vérification des alarmes dans ' . (($frequence * 60) - ($currentTime - $lastCheck)) . ' s (fréquence ' . $frequence . ' min)');
            return;
        }
        cache::set($keyCheck, $currentTime);
        /* interrupteur des alarmes sur OFF : aucune alarme évaluée ni répétée */
        if (!self::ethAlarmesActives($surveillancev2)) {
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] alarmes désactivées (interrupteur sur OFF) : aucune alarme évaluée');
            return;
        }
        /* fenêtre de tolérance des heures prévues : au moins une période de vérification */
        $fenetre = ($frequence * 60) + 10;

        $expectedStoppedTime    = -1;
        $expectedStartedTime    = -1;
        $expectedStartedTimeMin = -1;
        $expectedStartedTimeMax = -1;
        $expectedStoppedTimeMin = -1;
        $expectedStoppedTimeMax = -1;

        $configDebutheure = $surveillancev2->getConfiguration('debutheure', '');

        $configExpectedStoppedTime = $surveillancev2->ethGetDayValue($currentTime, 'expectedstoppedtime', '');
        $configExpectedStartedTime = $surveillancev2->ethGetDayValue($currentTime, 'expectedstartedtime', '');
        $configTempsMini           = self::ethNum($surveillancev2->ethGetDayValue($currentTime, 'tempsmini', 0));
        $configTempsMax            = self::ethNum($surveillancev2->ethGetDayValue($currentTime, 'tempsmax', 0));

        surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] temps mini (min) = ' . $configTempsMini .
                '; temps max (min) = ' . $configTempsMax);

        /* verification debut heure */
        if (self::ethHHMMToTimestamp($configDebutheure) !== null) {
            $debutHeure    = self::ethHHMMToTimestamp($configDebutheure);
            $debutHeureMin = $debutHeure - 120;
            $debutHeureMax = $debutHeure + 120;
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] heure de début prévue (min/prévue/max) = ' . date('H:i:s', $debutHeureMin) . '/' . date('H:i:s', $debutHeure) . '/' . date('H:i:s', $debutHeureMax));
        } else {
            $debutHeure    = $currentTime;
            $debutHeureMin = $debutHeure;
            $debutHeureMax = $debutHeure;
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] heure de début par défaut (min/prévue/max) = ' . date('H:i:s', $debutHeureMin) . '/' . date('H:i:s', $debutHeure) . '/' . date('H:i:s', $debutHeureMax));
        }

        if (self::ethHHMMToTimestamp($configExpectedStoppedTime) === null) {
            $expectedStoppedTime    = -1;
            $expectedStoppedTimeMin = -1;
            $expectedStoppedTimeMax = -1;
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] heure d\'arrêt prévue = ' . $expectedStoppedTime);
        } else {
            $expectedStoppedTime    = self::ethHHMMToTimestamp($configExpectedStoppedTime);
            $expectedStoppedTimeMin = $expectedStoppedTime;
            $expectedStoppedTimeMax = $expectedStoppedTime + $fenetre;
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] arrêt prévu entre ' . date('H:i:s', $expectedStoppedTimeMin) . ' et ' . date('H:i:s', $expectedStoppedTimeMax));
        }

        if (self::ethHHMMToTimestamp($configExpectedStartedTime) === null) {
            $expectedStartedTime    = -1;
            $expectedStartedTimeMin = -1;
            $expectedStartedTimeMax = -1;
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] heure de marche prévue = ' . $expectedStartedTime);
        } else {
            $expectedStartedTime    = self::ethHHMMToTimestamp($configExpectedStartedTime);
            $expectedStartedTimeMin = $expectedStartedTime;
            $expectedStartedTimeMax = $expectedStartedTime + $fenetre;
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] marche prévue entre ' . date('H:i:s', $expectedStartedTimeMin) . ' et ' . date('H:i:s', $expectedStartedTimeMax));
        }

        surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] état->' . $etat . ' alarme->' . $alarme
            . ' temps de fonctionnement courant(s)->' . ($etat == 1 ? $currentTempsFct : 0) . ' heure->' . date('H:i:s', $currentTime));

        /* état actuel de la condition de chaque alarme (sert à arrêter la répétition quand elle n'est plus vraie) */
        $condAlarmes = array(1 => false, 4 => false, 8 => false, 16 => false, 64 => false);

        /* Alarme code 1 si pas demarré a l'heure prevu + temps mini de fonctionnement et debut heure non vide */
        if ($condAlarmes[1] = self::ethLogTest($surveillancev2, '[ALARMES]', 'alarme 1 (pas démarré à l\'heure prévue + temps mini)', [
            'heure actuelle ' . date('H:i:s', $currentTime) . ' >= début+temps mini ' . date('H:i:s', $debutHeure + ($configTempsMini * 60)) => $currentTime >= ($debutHeure + ($configTempsMini * 60)),
            'état=0 (arrêté)' => $etat == 0,
            'temps mini(' . $configTempsMini . ' min) != 0' => $configTempsMini != 0,
        ])) {
            $firstAlarm = ($alarme == 0);
            self::ethRaiseAlarme($surveillancev2, 1, $alarme);
            if ($firstAlarm) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] alarme 1 : heure de début = ' . date('H:i:s', $debutHeure));
            }
        }
        /* alarme code 4 */
        if ($condAlarmes[4] = self::ethLogTest($surveillancev2, '[ALARMES]', 'alarme 4 (temps max dépassé)', [
            'temps de fct ' . $currentTempsFct . ' s >= temps max ' . ($configTempsMax * 60) . ' s' => $currentTempsFct >= ($configTempsMax * 60),
            'état=1 (marche)' => $etat === 1,
            'temps max(' . $configTempsMax . ' min) != 0' => $configTempsMax != 0,
        ])) {
            $firstAlarm = ($alarme == 0);
            self::ethRaiseAlarme($surveillancev2, 4, $alarme);
            if ($firstAlarm) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] alarme 4 : temps de fonctionnement = ' . $currentTempsFct);
            }
        }

        /* alarme code 8 */
        if ($condAlarmes[8] = self::ethLogTest($surveillancev2, '[ALARMES]', 'alarme 8 (arrêt prévu non respecté)', [
            'heure actuelle ' . date('H:i:s', $currentTime) . ' dans la fenêtre d\'arrêt prévu' => $currentTime >= $expectedStoppedTimeMin && $currentTime <= $expectedStoppedTimeMax,
            'état=1 (marche)' => $etat == 1,
            'arrêt prévu configuré' => $expectedStoppedTime != -1,
        ])) {
            $firstAlarm = ($alarme == 0);
            self::ethRaiseAlarme($surveillancev2, 8, $alarme);
            if ($firstAlarm) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] Alarme Expected ; heure d\'arrêt = ' . date('H:i:s', $expectedStoppedTimeMin) . '<' . date('H:i:s', $currentTime) . '>' . date('H:i:s', $expectedStoppedTimeMax));
            }
        }

        /* alarme code 16 */
        if ($condAlarmes[16] = self::ethLogTest($surveillancev2, '[ALARMES]', 'alarme 16 (marche prévue non respectée)', [
            'heure actuelle ' . date('H:i:s', $currentTime) . ' dans la fenêtre de marche prévue' => $currentTime >= $expectedStartedTimeMin && $currentTime <= $expectedStartedTimeMax,
            'état=0 (arrêté)' => $etat == 0,
            'marche prévue configurée' => $expectedStartedTime != -1,
        ])) {
            $firstAlarm = ($alarme == 0);
            self::ethRaiseAlarme($surveillancev2, 16, $alarme);
            if ($firstAlarm) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] Alarme Expected heure de démarrage = ' . date('H:i:s', $expectedStartedTimeMin) . '<' . date('H:i:s', $currentTime) . '>' . date('H:i:s', $expectedStartedTimeMax));
            }
        }
        /* alarme code 64 : inactivité trop longue (sa répétition éventuelle est gérée comme pour toutes les alarmes) */
        $inactiviteMax = self::ethNum($surveillancev2->ethGetDayValue($currentTime, 'inactivitemax', 0));
        if ($condAlarmes[64] = self::ethLogTest($surveillancev2, '[ALARMES]', 'alarme 64 (inactivité trop longue)', [
            'état=0 (arrêté)' => $etat == 0,
            'durée d\'inactivité max (' . $inactiviteMax . ' min) != 0' => $inactiviteMax != 0,
            'inactif depuis ' . $dureeInactif . ' s >= max ' . ($inactiviteMax * 60) . ' s' => $dureeInactif >= ($inactiviteMax * 60),
        ])) {
            $firstAlarm = ($alarme == 0);
            self::ethRaiseAlarme($surveillancev2, 64, $alarme);
            if ($firstAlarm) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] alarme 64 : inactif depuis ' . $dureeInactif . ' s');
            }
        }

        /* répétition des alarmes actives dont la case « Répéter » est cochée */
        self::ethRepeterAlarmes($surveillancev2, $currentTime, $condAlarmes);
    }

    /*
     * Répète les actions des alarmes actives pour lesquelles la répétition est activée
     * (case configuration "repeatN"), avec une période commune "inactiviterepeat" (minutes).
     */
    private static function ethRepeterAlarmes($surveillancev2, $currentTime, $condAlarmes = array())
    {
        $periode = max(1, (int) self::ethNum($surveillancev2->getConfiguration('inactiviterepeat', 15), 15));
        $actifs  = self::ethActiveCodes($surveillancev2->getCmd(null, 'code_alarme')->execCmd());
        foreach ($actifs as $code) {
            if ((int) self::ethNum($surveillancev2->getConfiguration('repeat' . $code, 0)) != 1) {
                continue;
            }
            /* la répétition s'arrête dès que la condition de l'alarme n'est plus vraie (le code reste affiché
               jusqu'à la remise à zéro, mais ses actions ne sont plus relancées) */
            if (!self::ethConditionAlarmeVraie($surveillancev2, $code, $condAlarmes)) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] alarme ' . $code . ' : condition plus vraie, répétition arrêtée');
                cache::set('surveillancev2::lastrepeat::' . $surveillancev2->getId() . '::' . $code, 0);
                continue;
            }
            $key  = 'surveillancev2::lastrepeat::' . $surveillancev2->getId() . '::' . $code;
            $last = (int) cache::byKey($key)->getValue(0);
            if ($last == 0) {
                /* alarme active avant l'activation de la répétition : le décompte commence maintenant */
                cache::set($key, $currentTime);
                continue;
            }
            if (($currentTime - $last) >= ($periode * 60 - 20)) {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] répétition de l\'alarme ' . $code . ' (période ' . $periode . ' min)');
                self::doAction('ethalEqAction', 'alarme', 0, $surveillancev2, $code, [], true);
                cache::set($key, $currentTime);
            } else {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ALARMES] alarme ' . $code . ' répétée dans ' . (($periode * 60) - ($currentTime - $last)) . ' s');
            }
        }
    }

    /*
     * La condition qui a déclenché l'alarme est-elle toujours vraie ?
     *   1, 4, 8, 16, 64 : résultat du test qui vient d'être fait ($condAlarmes)
     *   32              : le compteur est encore >= au seuil
     *   2               : événement ponctuel (arrêt avant le temps mini) : jamais répétée
     */
    private static function ethConditionAlarmeVraie($eq, $code, $condAlarmes)
    {
        if ($code == 2) {
            return false;
        }
        if ($code == 32) {
            $seuil = self::ethNum($eq->ethGetDayValue(time(), 'cptalarmehaute', 0));
            return $seuil != 0 && self::ethNum($eq->ethGetValue('count')) >= $seuil;
        }
        return !empty($condAlarmes[$code]);
    }

    /*
     * Remise à zéro MANUELLE d'une durée (commandes action, utilisables dans un scénario ou dans l'onglet Actions) :
     *   'fonctionnement' : la marche en cours repart de 0 (durées comparées par les alarmes 2 et 4) ; efface les codes 2 et 4.
     *                      Le temps d'activité TOTAL n'est pas modifié.
     *   'inactivite'     : la durée d'inactivité repart de 0 (alarme 64) ; efface le code 64 et son cycle de répétition.
     * Sans effet si l'équipement n'est pas dans l'état concerné (marche pour « fonctionnement », arrêt pour « inactivite »).
     */
    public static function ethRazDuree($eq, $type)
    {
        $now  = time();
        $etat = $eq->ethGetValue('etat');
        $nom  = self::ethLogName($eq);
        if ($type == 'fonctionnement') {
            if ($etat == 1) {
                $depuis = $now - (int) self::ethNum($eq->getConfiguration('startedtime', 0));
                /* le temps total reste inchangé : on reporte la période écoulée dans previoustpsfct */
                $eq->setConfiguration('previoustpsfct', self::ethNum($eq->getConfiguration('previoustpsfct', 0)) + $depuis);
                $eq->setConfiguration('startedtime', $now);
                self::ethSaveInterne($eq);
            }
            /* à l'arrêt : seule la valeur conservée de la dernière marche est remise à 0 */
            $eq->checkAndUpdateCmd('tempsfct', 0);
            $eq->checkAndUpdateCmd('tempsfct_hms', $eq->ethFormatTpsFct(0, 'durée de fonctionnement en cours (remise à 0)'));
            self::ethClearCode($eq, 2);
            self::ethClearCode($eq, 4);
            surveillancev2::ethLog($nom, 'debug', $eq->getName() . ' : [RAZ] durée de fonctionnement remise à 0 (équipement ' . ($etat == 1 ? 'en marche : la marche en cours repart de 0' : 'à l\'arrêt : valeur conservée effacée') . ', alarmes 2 et 4 effacées)');
        } else {
            self::ethRazInactivite($eq, $now);
            surveillancev2::ethLog($nom, 'debug', $eq->getName() . ' : [RAZ] durée d\'inactivité remise à 0 (équipement ' . ($etat == 1 ? 'en marche' : 'à l\'arrêt : le comptage repart de maintenant') . ', alarme 64 effacée)');
        }
    }

    /*
     * Remise à 0 de la durée d'inactivité cumulée, quel que soit l'état de l'équipement :
     * - cumul conservé (previousinactif) remis à 0 ;
     * - à l'arrêt, le comptage de la période en cours repart de maintenant ;
     * - le code d'alarme 64 est effacé.
     */
    private static function ethRazInactivite($eq, $now)
    {
        $etat = $eq->ethGetValue('etat');
        $eq->setConfiguration('previousinactif', 0);
        if ($etat == 0) {
            $eq->setConfiguration('stoppedtime', $now);
        }
        self::ethSaveInterne($eq);
        $eq->checkAndUpdateCmd('tempsinactif', 0);
        $eq->checkAndUpdateCmd('tempsinactif_hms', $eq->ethFormatTpsFct(0, 'durée d\'inactivité (remise à 0)'));
        self::ethClearCode($eq, 64);
    }

    /*
     * Commande « RAZ Alarmes » : remet à 0 le code d'alarme, quel que soit l'état de l'équipement.
     * Seuls l'état des alarmes est modifié (code_alarme, mémos internes des codes actifs, commande alarme,
     * cycles de répétition). La configuration de l'équipement n'est pas touchée et aucune action n'est lancée.
     */
    public static function ethRazAlarmes($eq)
    {
        $cmd = $eq->getCmd(null, 'code_alarme');
        $ancien = is_object($cmd) ? (int) self::ethNum($cmd->execCmd()) : 0;
        $eq->checkAndUpdateCmd('code_alarme', 0);
        $eq->checkAndUpdateCmd('alarme', 0);
        if (is_object($cmd)) {
            foreach ([1, 2, 4, 8, 16, 32, 64] as $c) {
                $cmd->setConfiguration('ethalarmecode' . $c, 0);
            }
            $cmd->save();
        }
        foreach ([1, 2, 4, 8, 16, 32, 64] as $c) {
            cache::set('surveillancev2::lastrepeat::' . $eq->getId() . '::' . $c, 0);
        }
        surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [RAZ] code d\'alarme remis à 0 (ancien code = ' . $ancien . ', aucune action lancée)');
    }

    /*
     * Interrupteur des alarmes (commande info « Alarmes activées », pilotée par le slider « Alarmes on/off ») :
     * sur OFF, aucune alarme n'est évaluée ni répétée. Les actions de type « Etat » ne sont pas concernées.
     * Une commande absente ou sans valeur (équipement créé avant cette option) = alarmes activées.
     */
    public static function ethAlarmesActives($_eq)
    {
        $cmd = $_eq->getCmd(null, 'alarmes_actives');
        if (!is_object($cmd)) {
            return true;
        }
        $v = $cmd->execCmd();
        return !($v === 0 || $v === '0' || $v === false);
    }

    public static function ethSetAlarmesActives($_eq, $_val)
    {
        $_val = ((int) $_val > 0) ? 1 : 0;
        $_eq->checkAndUpdateCmd('alarmes_actives', $_val);
        if ($_val == 0) {
            surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ALARMES] alarmes désactivées (interrupteur sur OFF) : plus aucune alarme évaluée, alarmes actives remises à 0');
            self::ethRazAlarmes($_eq);
        } else {
            surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ALARMES] alarmes activées (interrupteur sur ON) : évaluation à partir de la prochaine vérification');
        }
    }

    /*
     * RAZ du temps d'activité total : remet aussi à 0 le temps actif (marche en cours), efface les codes d'alarme
     * 2 et 4, quel que soit l'état de l'équipement. En marche, la marche en cours repart de maintenant.
     */
    public static function ethRazTempsActifTotal($eq)
    {
        $etat = $eq->ethGetValue('etat');
        if ($etat == 1) {
            $eq->setConfiguration('startedtime', time());
        }
        $eq->setConfiguration('previoustpsfct', 0);
        self::ethSaveInterne($eq);
        $eq->checkAndUpdateCmd('tempsfct', 0);
        $eq->checkAndUpdateCmd('tempsfct_hms', $eq->ethFormatTpsFct(0, 'durée de fonctionnement en cours (remise à 0)'));
        $eq->checkAndUpdateCmd('tempsfcttotal', 0);
        $eq->checkAndUpdateCmd('tempsfcttotal_hms', $eq->ethFormatTpsFct(0, 'temps d\'activité total (remis à 0)'));
        self::ethClearCode($eq, 2);
        self::ethClearCode($eq, 4);
        surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [RAZ] temps d\'activité total et durée de fonctionnement remis à 0 (équipement ' . ($etat == 1 ? 'en marche : la marche en cours repart de 0' : 'à l\'arrêt') . ', alarmes 2 et 4 effacées)');
    }

    /* Remet le compteur à 0 et efface l'alarme 32 (compteur haut) */
    public static function ethRazCompteur($eq)
    {
        $eq->checkAndUpdateCmd('count', 0);
        self::ethClearCode($eq, 32);
    }

    /* Efface un seul code d'alarme (ex. 64 après remise à zéro de l'inactivité) */
    private static function ethClearCode($eq, $code)
    {
        $cmd = $eq->getCmd(null, 'code_alarme');
        if ($cmd->getConfiguration('ethalarmecode' . $code) != 1) {
            return;
        }
        $reste = max(0, (int) self::ethNum($cmd->execCmd()) - $code);
        $eq->checkAndUpdateCmd('code_alarme', $reste);
        $cmd->setConfiguration('ethalarmecode' . $code, 0);
        $cmd->save();
        cache::set('surveillancev2::lastrepeat::' . $eq->getId() . '::' . $code, 0);
        if ($reste == 0) {
            $eq->checkAndUpdateCmd('alarme', 0);
        }
        surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [ALARMES] code d\'alarme ' . $code . ' effacé');
    }

    /*
     * Fonction exécutée automatiquement toutes les heures par Jeedom
      public static function cronHourly() {

      }
     */

    /*
     * Fonction exécutée automatiquement tous les jours par Jeedom
      public static function cronDayly() {

      }
     */

    public static function deadCmd()
    {
        /* @var $matches array */
        $result = [];
        foreach (eqLogic::byType('surveillancev2') as $surveillancev2) {
            /* @var $matches array */
            $matches = [];
            preg_match_all("/#([0-9]*)#/", $surveillancev2->getConfiguration('cmdequipement', ''), $matches);
            foreach ($matches[1] as $cmd_id) {
                if (!cmd::byId(str_replace('#', '', $cmd_id))) {
                    $result[] = array('detail' => 'Ethal Surveillance ' . $surveillancev2->getHumanName(), 'help' => 'Type de commande', 'who' => '#' . $cmd_id . '#');
                }
            }
        }
        return $result;
    }

    /* public function preInsert() {

      }

      public function postInsert() {

      }

      public function preSave() {

      }

      public function postSave() {

      }

      public function preUpdate() {

      } */

    /* Enregistrement interne (états, compteurs, heures) : ne relance pas postSave (qui relit le fichier des
       commandes et recrée le listener) ; postSave ne doit s'exécuter que sur un enregistrement fait par l'utilisateur. */
    /* ATTENTION : pas de propriété (même statique) ajoutée à la classe : Jeedom enregistre toutes les propriétés
       de l'équipement comme des colonnes de la base. L'indicateur est donc une variable statique de fonction. */
    private static function ethSaveInterneFlag($_set = null)
    {
        static $flag = false;
        if ($_set !== null) {
            $flag = (bool) $_set;
        }
        return $flag;
    }

    public static function ethSaveInterne($_eq)
    {
        self::ethSaveInterneFlag(true);
        try {
            $_eq->save();
        } finally {
            self::ethSaveInterneFlag(false);
        }
    }

    public function postSave()
    {
        if (self::ethSaveInterneFlag()) {
            return;
        }
        try {
            $this->ethCreateCmd('surveillancev2');
        } catch (\Throwable $e) {
            /* l'erreur est aussi écrite dans le log du plugin pour pouvoir la copier */
            surveillancev2::ethLog(self::ethLogName($this), 'error', $this->getName() . ' : postSave : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
            surveillancev2::ethLog(self::ethLogName($this), 'debug', $e->getTraceAsString());
            throw $e;
        }
    }

    /* ===================================================================================================
     *  JOURNAL DÉDIÉ PAR ÉQUIPEMENT
     *  Case « Journal dédié » (configuration logdedie) : si elle est cochée, les messages de l'équipement
     *  vont dans son propre fichier de log (configuration lognom, ex. surveillancev2_lumiere_ext_av),
     *  sinon dans le log général « surveillancev2 ».
     * =================================================================================================== */

    /* Nom du fichier de log à utiliser pour un équipement (objet), ou le log général. */
    /*
     * Écriture dans le log avec traduction selon la langue du système Jeedom.
     * Les messages sont écrits en français dans le code ; si la langue du système est l'anglais (en_US),
     * les morceaux de texte connus sont remplacés par leur traduction (fichier core/config/logs_en_US.json).
     * Toute autre langue : log en français.
     */
    public static function ethLog($_name, $_level, $_msg)
    {
        static $dict = null;
        static $init = false;
        if (!$init) {
            $init = true;
            try {
                $lang = (string) config::byKey('language', 'core', 'fr_FR');
            } catch (\Throwable $e) {
                $lang = 'fr_FR';
            }
            if (strpos($lang, 'en') === 0) {
                $fichier = __DIR__ . '/../config/logs_en_US.json';
                $json    = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;
                if (is_array($json)) {
                    $dict = $json;
                }
            }
        }
        if ($dict !== null && is_string($_msg)) {
            $_msg = strtr($_msg, $dict);
        }
        log::add($_name, $_level, $_msg);
    }

    public static function ethLogName($_eq = null)
    {
        static $synchro = array();
        if (!is_object($_eq) || $_eq->getConfiguration('logdedie', 0) != 1) {
            return 'surveillancev2';
        }
        $nom = trim((string) $_eq->getConfiguration('lognom', ''));
        if ($nom === '') {
            return 'surveillancev2';
        }
        /* journal dédié : ce fichier est forcé en niveau DEBUG (les autres logs du plugin gardent le niveau réglé
           dans la configuration du plugin). Écrit une seule fois par exécution, et seulement si nécessaire. */
        if (!isset($synchro[$nom])) {
            $synchro[$nom] = true;
            try {
                $debug = array('100' => '1', '200' => '0', '300' => '0', '400' => '0', '1000' => '0', 'default' => '0');
                if (config::byKey('log::level::' . $nom, 'core', '') != $debug) {
                    config::save('log::level::' . $nom, $debug, 'core');
                }
            } catch (\Throwable $e) {
                /* sans incidence : le fichier utilisera le niveau par défaut de Jeedom */
            }
        }
        return $nom;
    }

    /* Nom de fichier de log à partir du nom de l'équipement : lettres/chiffres/_ uniquement */
    private function ethBuildLogName()
    {
        $slug = strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $this->getName()));
        $slug = trim(preg_replace('/[^a-z0-9]+/', '_', $slug), '_');
        if ($slug === '') {
            $slug = 'equipement';
        }
        $base = 'surveillancev2_' . $slug;
        $nom  = $base;
        $i    = 2;
        /* évite qu'un autre équipement utilise déjà ce nom */
        $pris = array();
        foreach (eqLogic::byType('surveillancev2') as $autre) {
            if ($autre->getId() != $this->getId()) {
                $pris[] = (string) $autre->getConfiguration('lognom', '');
            }
        }
        while (in_array($nom, $pris, true)) {
            $nom = $base . '_' . $i++;
        }
        return $nom;
    }

    public function preSave()
    {
        /* journal dédié coché : fixer (une fois pour toutes) le nom du fichier, qui ne change plus si l'équipement est renommé */
        if ($this->getConfiguration('logdedie', 0) == 1 && trim((string) $this->getConfiguration('lognom', '')) === '') {
            $this->setConfiguration('lognom', $this->ethBuildLogName());
        }
        /* applique tout de suite le niveau debug au fichier dédié */
        if ($this->getConfiguration('logdedie', 0) == 1) {
            self::ethLogName($this);
        }
    }

    public function preRemove()
    {
        $listener = listener::byClassAndFunction('surveillancev2', 'checkequipement', ['equipement_id' => $this->getId()]);
        if (is_object($listener)) {
            surveillancev2::ethLog(self::ethLogName($this), 'debug', 'suppression du listener');
            $listener->remove();
        }
        /* supprime le fichier de log dédié de cet équipement s'il existe */
        $nomLog = trim((string) $this->getConfiguration('lognom', ''));
        if ($nomLog !== '' && $nomLog !== 'surveillancev2') {
            try {
                log::remove($nomLog);
            } catch (\Throwable $e) {
            }
        }
    }

    /*  public function postRemove() {

      }

      /*
     * Non obligatoire mais permet de modifier l'affichage du widget si vous en avez besoin
      public function toHtml($_version = 'dashboard') {

      }
     */

    /* public Ethal Surveillance plugin function */
    /* Verrou par équipement (fichier temporaire) : un seul traitement à la fois lit puis réenregistre un équipement
       (vérification, cron des alarmes, commandes RAZ). Il est tenu le moins longtemps possible : il est LIBÉRÉ pendant
       l'exécution des actions (voir doAction), qui peuvent être lentes. Ré-entrant dans un même processus.
       Modes : true = prendre, false = libérer, 'suspendre' = tout libérer (retourne le nombre de prises),
               'reprendre' = reprendre $_n fois. Attente maximale 5 s ; false si le verrou reste indisponible. */
    private static function ethVerrou($_id, $_mode, $_n = 1)
    {
        static $tenus = array();
        $_id = (int) $_id;
        if ($_id <= 0) {
            return false;
        }
        if ($_mode === 'suspendre') {
            if (!isset($tenus[$_id])) {
                return 0;
            }
            $n = $tenus[$_id]['n'];
            flock($tenus[$_id]['fh'], LOCK_UN);
            fclose($tenus[$_id]['fh']);
            unset($tenus[$_id]);
            return $n;
        }
        if ($_mode === true || $_mode === 'reprendre') {
            if (isset($tenus[$_id])) {
                $tenus[$_id]['n'] += ($_mode === 'reprendre') ? $_n : 1;
                return true;
            }
            $fh = @fopen(sys_get_temp_dir() . '/surveillancev2_verrou_' . $_id . '.lock', 'c');
            if (!$fh) {
                return false;
            }
            $fin = microtime(true) + 5;
            while (!flock($fh, LOCK_EX | LOCK_NB)) {
                if (microtime(true) > $fin) {
                    fclose($fh);
                    return false;
                }
                usleep(50000);
            }
            $tenus[$_id] = array('fh' => $fh, 'n' => ($_mode === 'reprendre') ? $_n : 1);
            return true;
        }
        if (isset($tenus[$_id])) {
            $tenus[$_id]['n']--;
            if ($tenus[$_id]['n'] <= 0) {
                flock($tenus[$_id]['fh'], LOCK_UN);
                fclose($tenus[$_id]['fh']);
                unset($tenus[$_id]);
            }
        }
        return true;
    }

    /* Après une action (exécutée verrou libéré), d'autres traitements ont pu modifier l'équipement :
       on relit les valeurs de fonctionnement avant de continuer, pour ne pas les écraser avec une copie périmée. */
    private static function ethRechargerEtat($_eq)
    {
        $frais = surveillancev2::byId($_eq->getId());
        if (!is_object($frais)) {
            return;
        }
        foreach (array('startedtime', 'stoppedtime', 'previoustpsfct', 'previousinactif', 'memocurrenttime', 'memocurrenttimestatus', 'memopuissance', 'lastrazperiodique') as $k) {
            $_eq->setConfiguration($k, $frais->getConfiguration($k, ''));
        }
    }

    public static function ethVerrouCmd($_id, $_prendre)
    {
        return self::ethVerrou($_id, $_prendre);
    }

    /* Point d'entrée (listener ou cron). Deux protections :
       - verrou par équipement : deux vérifications du même équipement ne tournent jamais en même temps
         (sinon elles se marchent dessus : compteur, heures, alarmes) ;
       - un déclenchement identique (même valeur, même date) arrivant juste après un autre est ignoré. */
    public static function checkequipement($_option)
    {
        $id  = isset($_option['equipement_id']) ? (int) $_option['equipement_id'] : 0;
        $eq  = ($id > 0) ? surveillancev2::byId($id) : null;
        $nom = self::ethLogName($eq);
        $nomEq = is_object($eq) ? $eq->getName() : ('id ' . $id);
        $verrou = self::ethVerrou($id, true);
        if ($id > 0 && !$verrou) {
            surveillancev2::ethLog($nom, 'debug', $nomEq . ' : [VÉRIF] équipement occupé par un autre traitement (plus de 5 s), vérification abandonnée');
            return;
        }
        try {
            if ($id > 0 && !isset($_option['origine']) && isset($_option['value'])) {
                $signature = (isset($_option['event_id']) ? $_option['event_id'] : '') . '|' . $_option['value'] . '|' . (isset($_option['datetime']) ? $_option['datetime'] : '');
                $cle  = 'surveillancev2::dernierdeclenchement::' . $id;
                $prec = cache::byKey($cle)->getValue(array('sig' => '', 'time' => 0));
                if (is_array($prec) && $prec['sig'] === $signature && (microtime(true) - (float) $prec['time']) < 3) {
                    surveillancev2::ethLog($nom, 'debug', $nomEq . ' : [VÉRIF] déclenchement en double ignoré (valeur ' . $_option['value'] . ', déjà traitée)');
                    return;
                }
                cache::set($cle, array('sig' => $signature, 'time' => microtime(true)), 60);
            }
            self::ethCheckequipement($_option);
        } finally {
            self::ethVerrou($id, false);
        }
    }

    private static function ethCheckequipement($_option)
    {
        $surveillancev2 = surveillancev2::byId($_option['equipement_id']);
        surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', '──────── Vérification démarrée (équipement id ' . (isset($_option['equipement_id']) ? $_option['equipement_id'] : '?') . ', déclencheur : ' . (isset($_option['origine']) ? $_option['origine'] : 'changement de valeur de la commande surveillée' . (isset($_option['value']) ? ' -> ' . $_option['value'] : '')) . ')');

        if (is_object($surveillancev2) && $surveillancev2->getIsEnable() == 1) {

            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] équipement trouvé et actif, analyse en cours');

            $equipementType         = '';
            $currentTime            = time();
            $minPuissanceDelaiReach = 0;

            $expectedStoppedTime    = -1;
            $expectedStartedTime    = -1;
            $expectedStartedTimeMin = -1;
            $expectedStartedTimeMax = -1;
            $expectedStoppedTimeMin = -1;
            $expectedStoppedTimeMax = -1;

            $etat   = $surveillancev2->ethGetValue('etat');
            $alarme = $surveillancev2->ethGetValue('alarme');

            $configCmdEquipement = $surveillancev2->getConfiguration('cmdequipement', '');
            $puissance           = self::ethNum($surveillancev2->getConfiguration('puissance', -100000), -100000);
            $minPuissance        = self::ethNum($surveillancev2->getConfiguration('minpuissance', 0));
            $maxPuissance        = self::ethNum($surveillancev2->getConfiguration('maxpuissance', -10000), -10000);
            $pGeneral            = $surveillancev2->getConfiguration('general', '');
            $memoPuissance       = $surveillancev2->getConfiguration('memopuissance', ''); // Feature used
            $configDebutheure    = $surveillancev2->getConfiguration('debutheure', '');

            $minPuissanceDelai     = self::ethNum($surveillancev2->getConfiguration('minpuissancedelai', 0));
            $memoCurrentTime       = self::ethNum($surveillancev2->getConfiguration('memocurrenttime', 0));
            $memoCurrentTimeStatus = self::ethNum($surveillancev2->getConfiguration('memocurrenttimestatus', 0));

            $configExpectedStoppedTime = $surveillancev2->ethGetDayValue($currentTime, 'expectedstoppedtime', '');
            $configExpectedStartedTime = $surveillancev2->ethGetDayValue($currentTime, 'expectedstartedtime', '');
            $configTempsMini           = self::ethNum($surveillancev2->ethGetDayValue($currentTime, 'tempsmini', 0));
            $configTempsMax            = self::ethNum($surveillancev2->ethGetDayValue($currentTime, 'tempsmax', 0));
            $configCptAlarmeHaute      = self::ethNum($surveillancev2->ethGetDayValue($currentTime, 'cptalarmehaute', 0));

            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] réglages : temps mini (min) = ' . $configTempsMini .
                    ' ; temps max (min) = ' . $configTempsMax .
                    ' ; seuil arrêt = ' . $minPuissance .
                    ' ; seuil marche = ' . $maxPuissance .
                    ' ; valeur = ' . $puissance);

            /* verification debut heure */
            if (self::ethHHMMToTimestamp($configDebutheure) !== null) {
                $debutHeure    = self::ethHHMMToTimestamp($configDebutheure);
                $debutHeureMin = $debutHeure - 120;
                $debutHeureMax = $debutHeure + 120;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] heure de début prévue (min/prévue/max) = ' . date('H:i:s', $debutHeureMin) . '/' . date('H:i:s', $debutHeure) . '/' . date('H:i:s', $debutHeureMax));
            } else {
                $debutHeure    = $currentTime;
                $debutHeureMin = $debutHeure;
                $debutHeureMax = $debutHeure;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] heure de début par défaut (min/prévue/max) = ' . date('H:i:s', $debutHeureMin) . '/' . date('H:i:s', $debutHeure) . '/' . date('H:i:s', $debutHeureMax));
            }

            if (self::ethHHMMToTimestamp($configExpectedStoppedTime) === null) {
                $expectedStoppedTime = -1;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] heure d\'arrêt prévue = ' . $expectedStoppedTime);
            } else {
                $expectedStoppedTime    = self::ethHHMMToTimestamp($configExpectedStoppedTime);
                $expectedStoppedTimeMin = $expectedStoppedTime;
                $expectedStoppedTimeMax = $expectedStoppedTime + 310;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] arrêt prévu entre ' . date('H:i:s', $expectedStoppedTimeMin) . ' et ' . date('H:i:s', $expectedStoppedTimeMax));
            }

            if (self::ethHHMMToTimestamp($configExpectedStartedTime) === null) {
                $expectedStartedTime = -1;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] heure de marche prévue = ' . $expectedStartedTime);
            } else {
                $expectedStartedTime    = self::ethHHMMToTimestamp($configExpectedStartedTime);
                $expectedStartedTimeMin = $expectedStartedTime;
                $expectedStartedTimeMax = $expectedStartedTime + 310;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] marche prévue entre ' . date('H:i:s', $expectedStartedTimeMin) . ' et ' . date('H:i:s', $expectedStartedTimeMax));
            }

            /* Verification de la commande de mesure de l'equipement */
            $cmdEquipement = self::ethGetCmd($configCmdEquipement);
            if (is_object($cmdEquipement)) {
                if ($cmdEquipement->getSubType() === 'numeric') {
                    $equipementType = 'numeric';
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] commande analogique : ' . $cmdEquipement->getHumanName() . ' ; valeur = ' . $cmdEquipement->execCmd());
                } elseif ($cmdEquipement->getSubType() === 'binary') {
                    $equipementType = 'binary';
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] commande logique : ' . $cmdEquipement->getHumanName() . ' ; état = ' . $cmdEquipement->execCmd());
                } else {
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] type de commande non reconnu : ' . $cmdEquipement->getHumanName());
                }
            } else {
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] commande surveillée introuvable');
                return;
            }

            $cmdValue = $cmdEquipement->execCmd();
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] valeur brute lue sur ' . $cmdEquipement->getHumanName() . '->' . var_export($cmdValue, true) . ' (type ' . $equipementType . ')');
            $compteur = self::ethNum($surveillancev2->getCmd(null, 'count')->execCmd());

            if ($pGeneral == '1' && $equipementType == 'numeric') {
                $cmdValue          = $cmdValue - $puissance;
                $minPuissance      = 0;
                $maxPuissance      = 0;
                $minPuissanceDelai = 0;
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] compteur général : seuils min/max mis à 0');
            }

            if ($equipementType == 'binary') {
                $minPuissance      = 0;
                $maxPuissance      = 1;
                $minPuissanceDelai = 0;
                $inverse           = $surveillancev2->getConfiguration('inverse', '0');
                if ($inverse == '0') {
                    $cmdValue = $cmdValue;
                }
                if ($inverse == '1') {
                    $cmdValue = !$cmdValue;
                }
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] commande logique : seuil marche = 1, seuil arrêt = 0, inversé = ' . $inverse);
            }
            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] état = ' . $etat . ' ; valeur lue = ' . $cmdValue . ' ; seuil arrêt = ' . $minPuissance . ' ; seuil marche = ' . $maxPuissance);
            /*
              0903 < 2330 < 0907
              2327 < 2330 < 2333
             */

            if ($equipementType == 'numeric' || $equipementType == 'binary') {

                if (self::ethLogTest($surveillancev2, '[VÉRIF]', 'démarrage équipement', [
                    'valeur ' . $cmdValue . ' >= seuil marche ' . $maxPuissance => $cmdValue >= $maxPuissance,
                    'état=0 (arrêté)' => $etat == 0,
                    'dans la plage d\'heure de début (ou aucune heure de début)' => (($currentTime >= $debutHeureMin && $currentTime <= $debutHeureMax) || $debutHeureMin == $debutHeure),
                ])) {

                    $etat = 1;
                    $surveillancev2->checkAndUpdateCmd('etat', $etat);

                    $surveillancev2->checkAndUpdateCmd('startedtime', date('H:i:s', $currentTime));
                    $surveillancev2->checkAndUpdateCmd('stoppedtime', '-');

                    $surveillancev2->checkAndUpdateCmd('count', $compteur + 1);

                    $surveillancev2->setConfiguration('startedtime', $currentTime);
                    $surveillancev2->setConfiguration('memopuissance', $cmdValue);
                    /* l'inactivité n'est pas remise à 0 : la période d'arrêt qui se termine est ajoutée au cumul conservé */
                    $stopRefDem = self::ethNum($surveillancev2->getConfiguration('stoppedtime', 0));
                    $cumulInact = self::ethNum($surveillancev2->getConfiguration('previousinactif', 0)) + ($stopRefDem > 0 ? max(0, $currentTime - $stopRefDem) : 0);
                    $surveillancev2->setConfiguration('previousinactif', $cumulInact);
                    $surveillancev2->setConfiguration('stoppedtime', 0);
                    self::ethSaveInterne($surveillancev2);
                    $surveillancev2->checkAndUpdateCmd('tempsinactif', $cumulInact);
                    $surveillancev2->checkAndUpdateCmd('tempsinactif_hms', $surveillancev2->ethFormatTpsFct($cumulInact, 'durée d\'inactivité conservée (équipement démarré)'));

                    //$alCode32 n'est pas utilsé, à supprimer ?
                    $alCode32 = $surveillancev2->getCmd(null, 'code_alarme')->getConfiguration('ethalarmecode32');
                    $alarme   = $surveillancev2->ethGetValue('alarme');
                    if ($alarme == 1) {
                        self::ethResetAlarme($surveillancev2);
                    }
                    $alarme = 0;

                    if (self::ethLogTest($surveillancev2, '[VÉRIF]', 'alarme 32 (compteur haut)', [
                        'compteur ' . ($compteur + 1) . ' >= seuil ' . $configCptAlarmeHaute => ($compteur + 1) >= $configCptAlarmeHaute,
                        'seuil != 0' => $configCptAlarmeHaute != 0,
                    ])) {
                        $firstAlarm = ($alarme == 0);
                        self::ethRaiseAlarme($surveillancev2, 32, $alarme);
                        if ($firstAlarm) {
                            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] valeur du compteur haut : ' . $surveillancev2->getCmd(null, 'count')->execCmd());
                        }
                        surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] changement d\'état : démarrage, nouvel état = ' . $etat . ' compteur->' . $surveillancev2->getCmd(null, 'count')->execCmd());
                    }
                    self::doAction('ethalEqAction', 'etat', 0, $surveillancev2);
                }


                /* gestion du delai sur la puissance mini */
                if ($cmdValue <= $minPuissance && $etat == 1 && $equipementType == 'numeric' && $pGeneral != '1' && $memoCurrentTimeStatus == 0) {
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] valeur ' . $cmdValue . ' <= seuil arrêt ' . $minPuissance . ' => début du délai avant arrêt (' . $minPuissanceDelai . ' min)');
                    $memoCurrentTime       = $currentTime;
                    $memoCurrentTimeStatus = 1;
                    $surveillancev2->setConfiguration('memocurrenttime', $memoCurrentTime);
                    $surveillancev2->setConfiguration('memocurrenttimestatus', $memoCurrentTimeStatus);
                    self::ethSaveInterne($surveillancev2);
                }

                if ($cmdValue >= $minPuissance && $etat == 1 && $equipementType == 'numeric' && $pGeneral != '1' && $memoCurrentTimeStatus == 1) {
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] valeur ' . $cmdValue . ' >= seuil arrêt ' . $minPuissance . ' => délai avant arrêt annulé');
                    $memoCurrentTime       = $currentTime;
                    $memoCurrentTimeStatus = 0;
                    $surveillancev2->setConfiguration('memocurrenttime', $memoCurrentTime);
                    $surveillancev2->setConfiguration('memocurrenttimestatus', $memoCurrentTimeStatus);
                    self::ethSaveInterne($surveillancev2);
                }
                /* End gestion du delai sur la puissance mini */

                if ($currentTime >= ($memoCurrentTime + ($minPuissanceDelai * 60)) && $memoCurrentTimeStatus == 1) {
                    $minPuissanceDelaiReach = 1;
                }

                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] value memoCurrentTimeStatus->' . $memoCurrentTimeStatus . ' value minPuissanceDelaiReach->' . $minPuissanceDelaiReach . ' value memoCurrentTime+minPuissanceDelai->' . ($memoCurrentTime + ($minPuissanceDelai * 60)));
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] état courant = ' . $etat . ' ; compteur = ' . $surveillancev2->getCmd(null, 'count')->execCmd());


                $stopDirect = ($cmdValue <= $minPuissance && ($equipementType == 'binary' || $pGeneral == '1') && $etat == 1);
                $stopDelai  = ($minPuissanceDelaiReach == 1 && $etat == 1);
                surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] TEST arrêt équipement : '
                    . 'arrêt direct (valeur ' . $cmdValue . ' <= seuil arrêt ' . $minPuissance . ' ; binaire ou compteur général ; état=1) = ' . ($stopDirect ? 'OUI' : 'non')
                    . ' ; arrêt après délai (délai atteint=' . $minPuissanceDelaiReach . ' ; état=1) = ' . ($stopDelai ? 'OUI' : 'non')
                    . ' => ' . (($stopDirect || $stopDelai) ? 'DÉCLENCHÉ' : 'non déclenché'));
                if ($stopDirect || $stopDelai) {

                    $etat                   = 0;
                    $minPuissanceDelaiReach = 0;

                    $surveillancev2->setConfiguration('memocurrenttime', 0);
                    $surveillancev2->setConfiguration('memocurrenttimestatus', 0);

                    $surveillancev2->checkAndUpdateCmd('etat', $etat);
                    $surveillancev2->checkAndUpdateCmd('stoppedtime', date('H:i:s', $currentTime));

                    $surveillancev2->setConfiguration('stoppedtime', $currentTime);
                    $surveillancev2->setConfiguration('memopuissance', 0);

                    $currentTempsFct      = $currentTime - self::ethNum($surveillancev2->getConfiguration('startedtime', 0));
                    $currentTempsFctTotal = self::ethNum($surveillancev2->getConfiguration('previoustpsfct', 0)) + $currentTempsFct;

                    $surveillancev2->setConfiguration('previoustpsfct', $currentTempsFctTotal);
                    self::ethSaveInterne($surveillancev2);

                    $fmtCurrentTempsFct      = $surveillancev2->ethFormatTpsFct($currentTempsFct, 'durée de fonctionnement en cours');
                    $fmtCurrentTempsFctTotal = $surveillancev2->ethFormatTpsFct($currentTempsFctTotal, 'temps d\'activité total');

                    $surveillancev2->checkAndUpdateCmd('tempsfct', $currentTempsFct);
                    $surveillancev2->checkAndUpdateCmd('tempsfct_hms', $fmtCurrentTempsFct);
                    $surveillancev2->checkAndUpdateCmd('tempsfcttotal', $currentTempsFctTotal);
                    $surveillancev2->checkAndUpdateCmd('tempsfcttotal_hms', $fmtCurrentTempsFctTotal);

                    /* Alarme Code 2 */
                    if (self::ethLogTest($surveillancev2, '[VÉRIF]', 'alarme 2 (arrêt avant temps mini)', [
                        'temps de fct ' . $currentTempsFct . ' s <= temps mini ' . ($configTempsMini * 60) . ' s' => $currentTempsFct <= ($configTempsMini * 60),
                        'temps mini(' . $configTempsMini . ' min) != 0' => $configTempsMini != 0,
                    ])) {
                        $firstAlarm = ($alarme == 0);
                        self::ethRaiseAlarme($surveillancev2, 2, $alarme);
                        if ($firstAlarm) {
                            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] alarme 2 (temps mini non atteint) : alarme = 1');
                        }
                    }

                    if (self::ethLogTest($surveillancev2, '[VÉRIF]', 'alarme 4 à l\'arrêt (temps max dépassé)', [
                        'temps de fct ' . $currentTempsFct . ' s >= temps max ' . ($configTempsMax * 60) . ' s' => $currentTempsFct >= ($configTempsMax * 60),
                        'temps max(' . $configTempsMax . ' min) != 0' => $configTempsMax != 0,
                    ])) {
                        $firstAlarm = ($alarme == 0);
                        self::ethRaiseAlarme($surveillancev2, 4, $alarme);
                        if ($firstAlarm) {
                            surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] alarme 4 (temps max dépassé) : alarme = 1');
                        }
                    }

                    self::doAction('ethalEqAction', 'etat', 1, $surveillancev2);

                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] heure de démarrage = ' . $surveillancev2->getConfiguration('startedtime') . ' ; heure d\'arrêt = ' . $currentTime);
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] temps mini (s) = ' . ($configTempsMini * 60) . ' ; temps de fonctionnement (s) = ' . $currentTempsFct);
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] temps max (s) = ' . ($configTempsMax * 60) . ' ; temps de fonctionnement (s) = ' . $currentTempsFct);
                    surveillancev2::ethLog(self::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [VÉRIF] changement d\'état : arrêt, nouvel état = ' . $etat);
                }
            }

            $currentTempsFct      = $currentTime - self::ethNum($surveillancev2->getConfiguration('startedtime', 0));
            $currentTempsFctTotal = self::ethNum($surveillancev2->getConfiguration('previoustpsfct', 0)) + $currentTempsFct;

            /* Les alarmes périodiques (1, 4, 8, 16, 64) sont vérifiées par ethCheckAlarmes() selon la fréquence de vérification configurée */

            if ($etat == 1) {
                $fmtCurrentTempsFct      = $surveillancev2->ethFormatTpsFct($currentTempsFct, 'durée de fonctionnement en cours');
                $fmtCurrentTempsFctTotal = $surveillancev2->ethFormatTpsFct($currentTempsFctTotal, 'temps d\'activité total');

                $surveillancev2->checkAndUpdateCmd('tempsfct', $currentTempsFct);
                $surveillancev2->checkAndUpdateCmd('tempsfct_hms', $fmtCurrentTempsFct);
                $surveillancev2->checkAndUpdateCmd('tempsfcttotal', $currentTempsFctTotal);
                $surveillancev2->checkAndUpdateCmd('tempsfcttotal_hms', $fmtCurrentTempsFctTotal);
            }
        }
    }

    /* plugin private static function */

    /**
     * Journalise (niveau debug) un test avec le détail de chacune de ses conditions
     * et retourne true si TOUTES les conditions sont vraies.
     */
    private static function ethLogTest($_eq, $_ctx, $_label, $_conds)
    {
        if (strpos($_label, 'alarme') === 0 && !self::ethAlarmesActives($_eq)) {
            surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : ' . $_ctx . ' ' . $_label . ' : alarmes désactivées, test ignoré');
            return false;
        }
        $parts  = [];
        $result = true;
        foreach ($_conds as $desc => $ok) {
            $parts[] = $desc . ' = ' . ($ok ? 'OUI' : 'non');
            if (!$ok) {
                $result = false;
            }
        }
        surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : ' . $_ctx . ' TEST ' . $_label . ' : ' . implode(' ; ', $parts) . ' => ' . ($result ? 'DÉCLENCHÉ' : 'non déclenché'));
        return $result;
    }

    /**
     * Retourne un nombre (int ou float) à partir d'une valeur de configuration / de commande
     * éventuellement vide ou non numérique (PHP 8 lève une TypeError sur '' + 1).
     */
    public static function ethNum($_value, $_default = 0)
    {
        if (is_int($_value) || is_float($_value)) {
            return $_value;
        }
        if (is_string($_value) && is_numeric(trim($_value))) {
            return trim($_value) + 0;
        }
        return $_default;
    }

    /**
     * Convertit une heure saisie au format HHMM (ex: 2330, 0905, 905) en timestamp du jour.
     * Retourne null si la valeur est vide ou invalide.
     */
    private static function ethHHMMToTimestamp($_value)
    {
        $value = trim((string) $_value);
        if ($value === '' || !ctype_digit($value) || strlen($value) > 4) {
            return null;
        }
        $value = str_pad($value, 4, '0', STR_PAD_LEFT);
        $hour  = (int) substr($value, 0, 2);
        $min   = (int) substr($value, 2, 2);
        if ($hour > 23 || $min > 59) {
            return null;
        }
        $date = new \DateTime();
        $date->setTime($hour, $min, 0);
        return $date->getTimestamp();
    }

    /**
     * Retourne la commande surveillée ou null (cmd::byString lève une exception si elle est introuvable).
     */
    private static function ethGetCmd($_human)
    {
        if ($_human === null || $_human === '') {
            return null;
        }
        try {
            $cmd = cmd::byString($_human);
            return is_object($cmd) ? $cmd : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function ethResetAlarme($eq)
    {

        $activeCodes = self::ethActiveCodes($eq->getCmd(null, 'code_alarme')->execCmd());
        $eq->checkAndUpdateCmd('alarme', 0);
        $eq->checkAndUpdateCmd('code_alarme', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode1', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode2', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode4', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode8', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode16', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode32', 0);
        $eq->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode64', 0);

        $eq->getCmd(null, 'code_alarme')->save();
        foreach ([1, 2, 4, 8, 16, 32, 64] as $c) {
            cache::set('surveillancev2::lastrepeat::' . $eq->getId() . '::' . $c, 0);
        }
        self::doAction('ethalEqAction', 'alarme', 1, $eq, null, $activeCodes);
        surveillancev2::ethLog(self::ethLogName($eq), 'debug', $eq->getName() . ' : [FIN ALARME] toutes les alarmes remises à 0');
    }

    private function ethAlarmeCode($code)
    {

        //$alCode = $eq->getConfiguration('alarmecode'.$code);
        $alCode = $this->getCmd(null, 'code_alarme')->getConfiguration('ethalarmecode' . $code);
        surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : [CODE ALARME] ajout du code ' . $code . ' (code alarme actuel = ' . $alCode . ')');

        if ($alCode != 1) {
            $this->checkAndUpdateCmd('code_alarme', self::ethNum($this->getCmd(null, 'code_alarme')->execCmd()) + $code);
            $this->getCmd(null, 'code_alarme')->setConfiguration('ethalarmecode' . $code, 1);
            $this->getCmd(null, 'code_alarme')->save();
            surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : [CODE ALARME] code ajouté au code alarme : ' . $code);
            return true;
        }
        return false;
    }

    /**
     * Active le code d'alarme puis exécute les actions d'alarme :
     * - actions filtrées sur des codes : exécutées dès que leur code devient actif (ou à chaque répétition de l'alarme 64) ;
     * - actions sans filtre : exécutées uniquement quand c'est la première alarme (alarme passe de 0 à 1), ou à chaque répétition.
     */
    private static function ethRaiseAlarme($_eq, $_code, &$_alarme, $_repeat = false)
    {
        $isNew = $_eq->ethAlarmeCode($_code);
        if ($isNew) {
            cache::set('surveillancev2::lastrepeat::' . $_eq->getId() . '::' . $_code, time());
        }
        $first = ($_alarme == 0);
        if ($first) {
            $_alarme = 1;
            $_eq->checkAndUpdateCmd('alarme', 1);
        }
        if ($first || $isNew || $_repeat) {
            self::doAction('ethalEqAction', 'alarme', 0, $_eq, $_code, [], ($first || $_repeat));
        } else {
            surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : alarme ' . $_code . ' déjà active : actions non relancées (elles ne repartent qu\'au prochain démarrage de l\'équipement, ou à chaque période si la case « Répéter » de l\'alarme est cochée)');
        }
    }

    /* Liste des codes d'alarme actifs à partir de la somme des codes (code_alarme) */
    private static function ethActiveCodes($_sum)
    {
        $active = [];
        foreach ([1, 2, 4, 8, 16, 32, 64] as $c) {
            if (((int) $_sum & $c) === $c) {
                $active[] = $c;
            }
        }
        return $active;
    }

    /* Convertit "1, 4;64" en [1, 4, 64] */
    private static function ethParseCodes($_value)
    {
        if (!is_string($_value) && !is_numeric($_value)) {
            return [];
        }
        $codes = [];
        foreach (preg_split('/[^0-9]+/', (string) $_value, -1, PREG_SPLIT_NO_EMPTY) as $c) {
            $codes[] = (int) $c;
        }
        return $codes;
    }

    private function ethFormatTpsFct($_val, $_label = 'durée')
    {
        $result = '';
        if ((floor($_val / (3600 * 24))) == 0) {
            $result = gmdate('H:i:s', $_val);
        } else {
            $result = strval(floor($_val / (3600 * 24))) . 'j ' . gmdate('H:i:s', $_val);
        }
        surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : [TEMPS] ' . $_label . ' = ' . $result . ' (' . (int) $_val . ' s)');
        return $result;
    }

    private function ethGetValue($_name,$_default = 0)
    {
        $result = $this->getCmd(null, $_name)->execCmd();
        if ($result === null || $result === '' || !is_numeric($result)) {
            $raw = $result;
            $this->checkAndUpdateCmd($_name, $_default);
            $result = $_default;
            surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : [LECTURE] ' . $_name . ' valeur non initialisée (' . var_export($raw, true) . ') => initialisée à->' . $result);
        } else {
            $result = (int) $result;
            surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : [LECTURE] ' . $_name . ' valeur = ' . $result);
        }
        return $result;
    }

    private function ethGetDayValue($_currentTime, $_key, $_default)
    {
        /* valeur propre au jour (1=lundi ... 7=dimanche) si renseignée, sinon valeur "Défaut", sinon valeur par défaut du plugin */
        $dayConfig = $this->getConfiguration(date('N', $_currentTime) . $_key, '');
        if ($dayConfig !== '' && $dayConfig !== null) {
            return $dayConfig;
        }
        $result = $this->getConfiguration($_key, '');
        if ($result === '' || $result === null) {
            return $_default;
        }
        return $result;
    }

    private static function doAction($_action, $_type, $_sens, $_eq, $_code = null, $_activeCodes = [], $_first = true)
    {
        $id = (int) $_eq->getId();
        $n  = self::ethVerrou($id, 'suspendre');
        try {
            return self::doActionInterne($_action, $_type, $_sens, $_eq, $_code, $_activeCodes, $_first);
        } finally {
            if ($n > 0) {
                self::ethVerrou($id, 'reprendre', $n);
                self::ethRechargerEtat($_eq);
            }
        }
    }

    /* Nom lisible d'une commande d'action (ex. #12718# -> [Chauffage][RAZ Durée Inactivité]) */
    private static function ethNomAction($_cmd)
    {
        try {
            $nom = cmd::cmdToHumanReadable($_cmd);
            if (is_string($nom) && $nom !== '' && $nom !== $_cmd) {
                return $nom . ' (' . $_cmd . ')';
            }
        } catch (\Throwable $e) {
        }
        return $_cmd;
    }

    /* Transition à l'origine d'une action : état de départ -> état d'arrivée (0 = arrêt / pas d'alarme, 1 = marche / alarme) */
    private static function ethLibelleTransition($_type, $_sens, $_code = null)
    {
        if ($_type == 'etat') {
            return $_sens == 0 ? 'état 0→1 : démarrage de l\'équipement' : 'état 1→0 : arrêt de l\'équipement';
        }
        return $_sens == 0 ? 'alarme 0→1 : déclenchement' . ($_code ? ' du code ' . $_code : '') : 'alarme 1→0 : fin d\'alarme';
    }

    private static function doActionInterne($_action, $_type, $_sens, $_eq, $_code = null, $_activeCodes = [], $_first = true)
    {

        $actions = $_eq->getConfiguration($_action, []);
        if (!is_array($actions)) {
            return;
        }
        surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] recherche des actions de type->' . $_type . ' sens->' . $_sens . ' parmi ' . count($actions) . ' action(s) configurée(s)');
        foreach ($actions as $action) {
            if (!isset($action['cmd'], $action['actionSens'], $action['actionType'])) {
                continue;
            }
            /* A revoir pas tres clair
              if (is_object($cmd) && $this->getId() == $cmd->getEqLogic_id()) {
              surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] commande de l\'action introuvable');
              continue;
              }
             */
            // IF a revoir pas terrible
            if ($action['actionSens'] == $_sens && $action['actionType'] == $_type) {
                /* filtre par code d'alarme (champ "Codes d'alarme" de l'action, vide = toutes les alarmes) */
                if ($_type == 'alarme') {
                    $codes = self::ethParseCodes(isset($action['alarmCodes']) ? $action['alarmCodes'] : '');
                    if ($_sens == 0) {
                        if (!empty($codes) && !in_array((int) $_code, $codes, true)) {
                            surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] action ' . $action['cmd'] . ' ignorée (réservée aux alarmes ' . implode(',', $codes) . ', alarme courante ' . $_code . ')');
                            continue;
                        }
                        if (empty($codes) && !$_first) {
                            surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] action ' . $action['cmd'] . ' ignorée (sans filtre : exécutée seulement à la première alarme)');
                            continue;
                        }
                    } elseif (!empty($codes) && count(array_intersect($codes, $_activeCodes)) == 0) {
                        surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] action ' . $action['cmd'] . ' ignorée à la fin d\'alarme (réservée aux alarmes ' . implode(',', $codes) . ', actives ' . implode(',', $_activeCodes) . ')');
                        continue;
                    }
                }
                try {
                    $options = [];
                    if (isset($action['options'])) {
                        $options = $action['options'];
                    }
                    if (isset($options['enable']) && $options['enable'] == '1') {
                        surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] exécutée : ' . self::ethNomAction($action['cmd']) . ' (' . self::ethLibelleTransition($_type, $_sens, $_code) . ') options->' . json_encode($options));
                        scenarioExpression::createAndExec('action', $action['cmd'], $options);
                    } else {
                        surveillancev2::ethLog(self::ethLogName($_eq), 'debug', $_eq->getName() . ' : [ACTION] action ' . $action['cmd'] . ' ignorée (case « Activer » décochée)');
                    }
                } catch (\Throwable $e) {
                    surveillancev2::ethLog(self::ethLogName($_eq), 'error', __('Erreur lors de l\'éxecution de ', __FILE__) . $action['cmd'] . __('. Détails : ', __FILE__) . $e->getMessage());
                }
            }
        }
    }

    private function ethCreateCmd($_name)
    {
        /* commande alarme code fonctionnement
          debut heure : 1
          Temps mini : 2
          Temps maxi : 4
          Arret prevu : 8
          Marche prevu : 16
          Compteur haut : 32
          Inactivité trop longue : 64
         */
        /* verify if the file existe */
        if (!is_file(dirname(__FILE__) . '/../config/devices/' . $_name . '.json')) {
            surveillancev2::ethLog(self::ethLogName($this), 'error', 'fichier commande pas trouvé');
            return;
        }
        /* verify if the content is json type */
        $content = file_get_contents(dirname(__FILE__) . '/../config/devices/' . $_name . '.json');
        if (!is_json($content)) {
            surveillancev2::ethLog(self::ethLogName($this), 'error', 'fichier commande impossible à lire');
            return;
        }
        /* verify if the content is well formated */
        $device = json_decode($content, true);
        if (!is_array($device) || !isset($device['commands'])) {
            surveillancev2::ethLog(self::ethLogName($this), 'error', 'format fichier commande json mauvais');
            return;
        }
        surveillancev2::ethLog(self::ethLogName($this), 'debug', 'fichier de description des commandes trouvé');
        /* create command */
        $commands = $device['commands'];
        $existingCmds = $this->getCmd();
        foreach ($commands as $command) {
            $cmd            = null;
            /* locate existing command */
            foreach ($existingCmds as $existingCmd) {
                if ((isset($command['logicalId']) && $existingCmd->getLogicalId() == $command['logicalId'])) {
                    $cmd = $existingCmd;
                    break;
                }
            }
            // if not exist create the command
            if ($cmd === null || !is_object($cmd)) {
                $cmd = new surveillancev2Cmd();
                $cmd->setEqLogic_id($this->getId());
                /* nom de la commande traduit selon la langue du système (core/i18n/<langue>.json) */
                if (isset($command['name'])) {
                    $command['name'] = __($command['name'], __FILE__);
                }
                utils::a2o($cmd, $command);
                $cmd->save();
                surveillancev2::ethLog(self::ethLogName($this), 'debug', 'création de la commande : ' . $command['logicalId']);
            } elseif (isset($command['order'])) {
                /* commande existante : on ne met à jour que sa place dans la tuile (ordre et retour à la ligne),
                   sans toucher aux autres réglages faits par l'utilisateur (nom, historique, widget…) */
                $retour  = (isset($command['display']['forceReturnLineBefore']) && $command['display']['forceReturnLineBefore']) ? '1' : '0';
                $change  = false;
                if ((string) $cmd->getOrder() !== (string) $command['order']) {
                    $cmd->setOrder($command['order']);
                    $change = true;
                }
                if ((string) $cmd->getDisplay('forceReturnLineBefore', '0') !== $retour) {
                    $cmd->setDisplay('forceReturnLineBefore', $retour);
                    $change = true;
                }
                if ($change) {
                    $cmd->save();
                    surveillancev2::ethLog(self::ethLogName($this), 'debug', 'tuile : place de la commande ' . $command['logicalId'] . ' mise à jour');
                }
            /*
            } else {
                $cmd = surveillancev2Cmd::byEqLogicIdAndLogicalId($this->getId(), $command['logicalId']);
                utils::a2o($cmd, $command);
                $cmd->save();
                surveillancev2::ethLog(self::ethLogName($this), 'debug', 'mise à jour de la commande : ' . $command['logicalId']);
            */
            }

        }

        /* interrupteur des alarmes : le slider est lié à l'info « Alarmes activées » (valeur initiale = ON) */
        $cmdInfoAl   = $this->getCmd(null, 'alarmes_actives');
        $cmdSliderAl = $this->getCmd(null, 'alarmes_onoff');
        if (is_object($cmdInfoAl)) {
            $vAl = $cmdInfoAl->execCmd();
            if ($vAl === null || $vAl === '') {
                $this->checkAndUpdateCmd('alarmes_actives', 1);
            }
            if (is_object($cmdSliderAl) && (string) $cmdSliderAl->getValue() !== (string) $cmdInfoAl->getId()) {
                $cmdSliderAl->setValue($cmdInfoAl->getId());
                $cmdSliderAl->save();
            }
            /* widget du plugin (boutons ON / OFF) à la place du curseur standard, sauf si l'utilisateur en a choisi un autre */
            if (is_object($cmdSliderAl)) {
                $chgTpl = false;
                foreach (array('dashboard', 'mobile') as $vTpl) {
                    $tplAct = (string) $cmdSliderAl->getTemplate($vTpl, '');
                    if ($tplAct === '' || $tplAct === 'default' || $tplAct === 'core::default') {
                        $cmdSliderAl->setTemplate($vTpl, 'surveillancev2::alarmesonoff');
                        $chgTpl = true;
                    }
                }
                if ($chgTpl) {
                    $cmdSliderAl->save();
                }
            }
            /* curseur limité à 0 ou 1 (pas de 1) pour les équipements créés avant cette règle */
            if (is_object($cmdSliderAl) && (string) $cmdSliderAl->getConfiguration('step', '') !== '1') {
                $cmdSliderAl->setConfiguration('minValue', 0);
                $cmdSliderAl->setConfiguration('maxValue', 1);
                $cmdSliderAl->setConfiguration('step', 1);
                $cmdSliderAl->setDisplay('step', 1);
                $cmdSliderAl->save();
            }
        }

        /* listener de la mesure de puissance our de la commande d'etat */
        $cmdSurveillee = trim((string) $this->getConfiguration('cmdequipement', ''));
        if ($this->getIsEnable() == 1 && $cmdSurveillee === '') {
            /* nouvel équipement : pas encore de commande à surveiller, donc pas de listener */
            $listener = listener::byClassAndFunction('surveillancev2', 'checkequipement', array('equipement_id' => $this->getId()));
            if (is_object($listener)) {
                $listener->remove();
            }
            surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : aucune commande surveillée renseignée, listener non créé');
        } elseif ($this->getIsEnable() == 1) {
            $this->ethNettoyerListeners();
            $listener = listener::byClassAndFunction('surveillancev2', 'checkequipement', array('equipement_id' => $this->getId()));
            if (!is_object($listener)) {
                surveillancev2::ethLog(self::ethLogName($this), 'debug', 'création du listener');
                $listener = new listener();
            }
            $listener->setClass('surveillancev2');
            $listener->setFunction('checkequipement');
            $listener->setOption(array('equipement_id' => $this->getId()));
            $listener->emptyEvent();
            $listener->addEvent($this->getConfiguration('cmdequipement'));

            $listener->save();
            surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : mise à jour du listener, id = ' . $listener->getId() . ' événement surveillé->' . $this->getConfiguration('cmdequipement') . ' option->' . json_encode($listener->getOption()));
        }
    }

    /* Supprime les listeners en double de cet équipement (même fonction, identifiant écrit "12" ou 12) :
       chaque doublon relancerait la vérification à chaque changement de valeur. */
    private function ethNettoyerListeners()
    {
        $gardes = 0;
        foreach (listener::byClass('surveillancev2') as $l) {
            if ($l->getFunction() != 'checkequipement') {
                continue;
            }
            $opt = $l->getOption();
            if (!is_array($opt) || !isset($opt['equipement_id']) || (int) $opt['equipement_id'] != (int) $this->getId()) {
                continue;
            }
            $gardes++;
            if ($gardes > 1) {
                surveillancev2::ethLog(self::ethLogName($this), 'debug', $this->getName() . ' : listener en double supprimé, id = ' . $l->getId());
                $l->remove();
            }
        }
    }

    /* public plugin function */

    public function ethCumulTps($_startDate = null, $_endDate = null)
    {
        $result       = [];
        $prevValue    = 0;
        $prevDatetime = 0;
        $day          = null;

        $etatCmd      = $this->getCmd(null, 'etat');
        if (!is_object($etatCmd)) {
            return $result;
        }
        foreach ($etatCmd->getHistory($_startDate, $_endDate) as $history) {
            if (date('Y-m-d', strtotime($history->getDatetime())) != $day && $prevValue == 1 && $day != null) {
                if (strtotime($day . ' 23:59:59') > $prevDatetime) {
                    $result[$day][1] += (strtotime($day . ' 23:59:59') - $prevDatetime) / 3600;
                }
                $prevDatetime = strtotime(date('Y-m-d 00:00:00', strtotime($history->getDatetime())));
            }
            $day = date('Y-m-d', strtotime($history->getDatetime()));
            if (!isset($result[$day])) {
                $result[$day] = array(strtotime($day . ' 00:00:00 UTC') * 1000, 0);
            }
            if ($history->getValue() == 1 && $prevValue == 0) {
                $prevDatetime = strtotime($history->getDatetime());
                $prevValue    = 1;
            }
            if ($history->getValue() == 0 && $prevValue == 1) {
                if ($prevDatetime > 0 && strtotime($history->getDatetime()) > $prevDatetime) {
                    $result[$day][1] += (strtotime($history->getDatetime()) - $prevDatetime) / 3600;
                }
                $prevValue = 0;
            }
        }

        return $result;
    }

    // Not used , work in progress
    public function ethCumulCpt($startDate = null, $endDate = null)
    {
        $result       = [];
        $prevValue    = 0;
        $prevDatetime = 0;
        $day          = null;

        $cptCmd       = $this->getCmd(null, 'count');
        if (!is_object($cptCmd)) {
            return $result;
        }
        foreach ($cptCmd->getHistory($startDate, $endDate) as $history) {
            if (date('Y-m-d', strtotime($history->getDatetime())) != $day && $prevValue == 1 && $day !== null) {
                if (strtotime($day . ' 23:59:59') > $prevDatetime) {
                    $result[$day][1] += (strtotime($day . ' 23:59:59') - $prevDatetime) / 3600;
                }
                $prevDatetime = strtotime(date('Y-m-d 00:00:00', strtotime($history->getDatetime())));
            }
            $day = date('Y-m-d', strtotime($history->getDatetime()));
            if (!isset($result[$day])) {
                $result[$day] = array(strtotime($day . ' 00:00:00 UTC') * 1000, 0);
            }
            if ($history->getValue() == 1 && $prevValue == 0) {
                $prevDatetime = strtotime($history->getDatetime());
                $prevValue    = 1;
            }
            if ($history->getValue() == 0 && $prevValue == 1) {
                if ($prevDatetime > 0 && strtotime($history->getDatetime()) > $prevDatetime) {
                    $result[$day][1] += (strtotime($history->getDatetime()) - $prevDatetime) / 3600;
                }
                $prevValue = 0;
            }
        }

        return $result;
    }

}

class surveillancev2Cmd extends cmd
{
    /*
     * Non obligatoire permet de demander de ne pas supprimer les commandes même si elles ne sont pas dans la nouvelle configuration de l'équipement envoyé en JS
      public function dontRemoveCmd() {
      return true;
      }
     */

    public function execute($_options = [])
    {
        $eqId = $this->getEqLogic_id();
        surveillancev2::ethVerrouCmd($eqId, true);
        try {
            $this->ethExecuteInterne($_options);
        } finally {
            surveillancev2::ethVerrouCmd($eqId, false);
        }
    }

    private function ethExecuteInterne($_options = [])
    {
        /* équipement rechargé sous verrou : pas de copie périmée */
        $surveillancev2 = surveillancev2::byId($this->getEqLogic_id());
        if (!is_object($surveillancev2)) {
            $surveillancev2 = $this->getEqLogic();
        }

        surveillancev2::ethLog(surveillancev2::ethLogName($surveillancev2), 'debug', $surveillancev2->getName() . ' : [ACTION] commande exécutée : ' . $this->getLogicalId());

        if ($this->getLogicalId() == 'setcountplus') {
            $compteur = surveillancev2::ethNum($surveillancev2->getCmd(null, 'count')->execCmd());
            $surveillancev2->checkAndUpdateCmd('count', $compteur + 1);
            surveillancev2::ethLog(surveillancev2::ethLogName($surveillancev2), 'debug', 'compteur +1');
        }
        if ($this->getLogicalId() == 'setcountmoins') {
            $compteur = surveillancev2::ethNum($surveillancev2->getCmd(null, 'count')->execCmd());
            $surveillancev2->checkAndUpdateCmd('count', $compteur - 1);
            surveillancev2::ethLog(surveillancev2::ethLogName($surveillancev2), 'debug', 'compteur -1');
        }
        if ($this->getLogicalId() == 'razcount') {
            surveillancev2::ethRazCompteur($surveillancev2);
            surveillancev2::ethLog(surveillancev2::ethLogName($surveillancev2), 'debug', 'RAZ du compteur');
        }
        if ($this->getLogicalId() == 'raztempsfcttotal') {
            surveillancev2::ethRazTempsActifTotal($surveillancev2);
        }
        if ($this->getLogicalId() == 'raztempsfct') {
            surveillancev2::ethRazDuree($surveillancev2, 'fonctionnement');
        }
        if ($this->getLogicalId() == 'raztempsinactif') {
            surveillancev2::ethRazDuree($surveillancev2, 'inactivite');
        }
        if ($this->getLogicalId() == 'razalarmes') {
            surveillancev2::ethRazAlarmes($surveillancev2);
        }
        if ($this->getLogicalId() == 'razall') {
            surveillancev2::ethRazTempsActifTotal($surveillancev2);
            surveillancev2::ethRazCompteur($surveillancev2);
            surveillancev2::ethLog(surveillancev2::ethLogName($surveillancev2), 'debug', 'RAZ de tout (compteur, temps actif total et durée de fonctionnement)');
        }
        if ($this->getLogicalId() == 'alarmes_onoff') {
            $val = (isset($_options['slider']) && is_numeric($_options['slider']) && $_options['slider'] > 0) ? 1 : 0;
            surveillancev2::ethSetAlarmesActives($surveillancev2, $val);
        }
    }

}