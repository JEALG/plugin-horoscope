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

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function horoscope_install()
{
    // Config CRON
    config::save('functionality::cron::enable', 1, 'horoscope');

    $cron = cron::byClassAndFunction('horoscope', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
}

function horoscope_update()
{
    // Pas de clé API (aucune API plugin exposée) : purge d'une éventuelle clé héritée
    horoscope_removeApiKey();

    $cron = cron::byClassAndFunction('horoscope', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
    config::save('functionality::cron::enable', 1, 'horoscope');
    horoscope_removeOldFiles();

    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 1/3 :/fg:───▶︎ ' . (__('Mise en place des nouveautés', __FILE__)));
    // Option "Utiliser le http au lieu du https" retirée (servait uniquement au site Astroo)
    config::remove('horoscope_use_http', 'horoscope');
    // Sites Astroo et Sigastra retirés : remplacés par Astroway (Sigastra demande une clé partenaire depuis le 15/10/2026)
    $types = array(
        'astro_jour' => 'APIastroway_daily',
        'sigastra_day' => 'APIastroway_daily',
        'sigastra_weekly' => 'APIastroway_weekly',
        'sigastra_monthly' => 'APIastroway_monthly',
        'astro_hebdo' => 'APIastroway_weekly',
        'astro_jour_hebdo' => 'APIastroway_weekly',
    );
    foreach (eqLogic::byType('horoscope') as $eqLogic) {
        $type = (string) $eqLogic->getConfiguration('type_horoscope');
        if (isset($types[$type])) {
            $eqLogic->setConfiguration('type_horoscope', $types[$type]);
            $eqLogic->save(true);
            log::add('horoscope', 'debug', '│ ───▶︎ ' . $eqLogic->getHumanName() . ' : ' . __('Remplacement source', __FILE__) . ' ' . $type . ' ───▶︎ ' . $types[$type]);
        }
        // Langue de l'horoscope (nouveau réglage) : langue de Jeedom, ou français si elle n'est pas dans la liste
        if ((string) $eqLogic->getConfiguration('lang') === '') {
            $eqLogic->setConfiguration('lang', horoscope::defaultLang());
            $eqLogic->save(true);
            log::add('horoscope', 'debug', '│ ───▶︎ ' . $eqLogic->getHumanName() . ' : ' . __('Langue de l\'horoscope', __FILE__) . ' ───▶︎ ' . $eqLogic->getConfiguration('lang'));
        }
    }

    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 2/3 :/fg:───▶︎ ' . (__('Nettoyage suite au changement de source', __FILE__)));
    // Anciennes commandes des sites remplacés : RSS (Amour, Argent...), Astroo (horoscope hebdomadaire par décan), Sigastra (rubriques et notes)
    foreach (array('Amour', 'Argent', 'Santé', 'Travail', 'Famille', 'Viesociale', 'Nombredechance', 'Clindoeil', 'Citationdujour', 'date_hebdo', '1_DECAN', '2_DECAN', '3_DECAN', 'url_weekly', 'loveLine', 'workLine', 'energyLine', 'advice', 'love', 'work', 'energy') as $logicalId) {
        horoscope_removeLogicId($logicalId);
    }
    // Horoscope traduit (logicalId horoscope_FR) : uniquement pour les textes anglais (Freehoroscopeapi), jamais mis à jour pour les autres sites
    foreach (eqLogic::byType('horoscope') as $eqLogic) {
        $cmd = $eqLogic->getCmd('info', 'horoscope_FR');
        if (is_object($cmd) && stripos((string) $eqLogic->getConfiguration('type_horoscope'), 'freehoroscopeapi') === false) {
            $cmd->remove();
        }
    }

    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 3/3 :/fg:───▶︎ ' . (__('Sauvegarde des équipements', __FILE__)));
    // Sauvegarde complète (postSave) : nouvelles commandes créées puis horoscope mis à jour pour les équipements actifs
    // Erreur d'un équipement (configuration incomplète, site indisponible) déjà ajoutée au log par le plugin : la mise à jour continue avec les suivants
    horoscope_removeConstantCalcul();
    foreach (eqLogic::byType('horoscope') as $eq) {
        try {
            $eq->save();
        } catch (Throwable $e) {
        }
    }

    // Sécurité : si une clé API subsiste malgré la purge, la désactiver et la restreindre
    horoscope_disableApiKey();
}

// Fonctions préfixées par l'id du plugin : pas de conflit avec les mêmes fonctions d'un autre plugin chargées dans le même processus PHP
function horoscope_updateLogicalId($eqLogic, $from, $to = null, $SubType = null)
{
    //  Fonction pour renommer une commande
    $cmd = $eqLogic->getCmd(null, $from);
    if (is_object($cmd)) {
        //changement equipement
        if ($to != null) {
            $cmd->setLogicalId($to);
        }
        //Update sous type
        if ($SubType != null) {
            $cmd->setSubType($SubType);
        }
        $cmd->save(true);
    }
}

// Fichiers des anciennes versions supprimés à la mise à jour (la mise à jour du plugin ne retire pas les fichiers absents de la nouvelle version)
function horoscope_removeOldFiles()
{
    $oldFiles = array(
        // Fichier de présentation du dépôt GitHub, inutile dans Jeedom
        'README.md',
        // Configuration du plugin : seule option (http au lieu de https) retirée avec le site Astroo
        'plugin_info/configuration.php',
        // Fichier ajax sans action utilisée par le plugin
        'core/ajax/horoscope.ajax.php',
        // Anciennes images noires des signes de la page de configuration (remplacées par les cartes core/config/img)
        'core/img/belier.png',
        'core/img/taureau.png',
        'core/img/gemeaux.png',
        'core/img/cancer.png',
        'core/img/lion.png',
        'core/img/vierge.png',
        'core/img/balance.png',
        'core/img/scorpion.png',
        'core/img/sagittaire.png',
        'core/img/capricorne.png',
        'core/img/verseau.png',
        'core/img/poissons.png',
        'core/img/default.png',
    );
    $root = dirname(__FILE__) . '/../';
    foreach ($oldFiles as $oldFile) {
        if (!file_exists($root . $oldFile)) {
            continue;
        }
        unlink($root . $oldFile);
        log::add('horoscope', 'debug', '| :fg-info:───▶︎ ' . __('Suppression du fichier', __FILE__) . ' ::/fg: ' . $oldFile);
        // Dossier vidé par la suppression retiré lui aussi (jamais la racine du plugin)
        $dir = dirname($root . $oldFile);
        if (realpath($dir) !== realpath($root) && count(scandir($dir)) == 2) {
            rmdir($dir);
        }
    }
}

function horoscope_remove()
{
    $cron = cron::byClassAndFunction('horoscope', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
    // Suppression Clef API
    horoscope_removeApiKey();
}
// Commande $cmdDel (logicalId) supprimée de tous les équipements
function horoscope_removeLogicId($cmdDel)
{
    foreach (eqLogic::byType('horoscope') as $eqLogic) {
        $cmd = $eqLogic->getCmd(null, $cmdDel);
        if (is_object($cmd)) {
            $cmd->remove();
        }
    }
}

// Correction du 27/12/2026 : formule de calcul réduite à un nombre (ex. "360", reste d'anciennes versions de la création des commandes) : la commande valait toujours ce nombre ; formule supprimée
// Seul un nombre seul est supprimé : une formule de l'utilisateur (avec #value#, une autre commande ou une fonction) est conservée
function horoscope_removeConstantCalcul()
{
    foreach (eqLogic::byType('horoscope') as $eqLogic) {
        foreach ($eqLogic->getCmd('info') as $cmd) {
            $calcul = trim((string) $cmd->getConfiguration('calculValueOffset', ''));
            if ($calcul !== '' && is_numeric($calcul)) {
                $cmd->setConfiguration('calculValueOffset', '');
                $cmd->save(true);
                log::add('horoscope', 'debug', '│ ───▶︎ ' . $eqLogic->getHumanName() . ' : ' . $cmd->getName() . ' : ' . __('formule de calcul incorrecte supprimée', __FILE__) . ' (' . $calcul . ')');
            }
        }
    }
}

// Purge d'une éventuelle clé API héritée (aucune API plugin exposée) : appelée au début de update et dans remove
function horoscope_removeApiKey()
{
    $pluginId = basename(realpath(__DIR__ . '/..'));
    config::remove('api', $pluginId);
    config::remove("api::{$pluginId}::mode");
    config::remove("api::{$pluginId}::restricted");
}

// Sécurité : si une clé API subsiste malgré la purge, la désactiver et la restreindre
function horoscope_disableApiKey()
{
    $pluginId = basename(realpath(__DIR__ . '/..'));
    if (config::byKey('api', $pluginId) !== '') {
        config::save("api::{$pluginId}::mode", 'disable');
        config::save("api::{$pluginId}::restricted", 1);
    }
}
