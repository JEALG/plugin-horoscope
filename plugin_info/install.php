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
    //Clef API    
    jeedom::getApiKey('horoscope');
    $pluginId = basename(realpath(__DIR__ . '/..'));
    config::save('api', config::genKey(), $pluginId);
    config::save("api::{$pluginId}::mode", 'disable');
    config::save("api::{$pluginId}::restricted", 1);

    // Config CRON
    config::save('functionality::cron::enable', 1, 'horoscope');
    config::save('horoscope_use_http', false, 'horoscope');

    $cron = cron::byClassAndFunction('horoscope', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
}

function horoscope_update()
{
    // Clef API
    jeedom::getApiKey('horoscope');
    $pluginId = basename(realpath(__DIR__ . '/..'));
    config::save('api', config::genKey(), $pluginId);
    config::save("api::{$pluginId}::mode", 'disable');
    config::save("api::{$pluginId}::restricted", 1);

    $cron = cron::byClassAndFunction('horoscope', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
    config::save('functionality::cron::enable', 1, 'horoscope');
    $plugin = plugin::byId('horoscope');
    $eqLogics = eqLogic::byType($plugin->getId());
    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 1/5 :/fg:───▶︎ ' . (__('Mise en place des nouveautés', __FILE__)));
    // foreach ($eqLogics as $eqLogic) {
    //}

    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 2/5 :/fg:───▶︎ ' . (__('Netoyage suite changement source', __FILE__)));
    removeLogicId('Amour');
    removeLogicId('Argent');
    removeLogicId('Santé');
    removeLogicId('Travail');
    removeLogicId('Famille');
    removeLogicId('Viesociale');
    removeLogicId('Nombredechance');
    removeLogicId('Clindoeil');
    removeLogicId('Citationdujour');

    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 3/5 :/fg:───▶︎ ' . (__('Sauvegarde des équipements', __FILE__)));

    //resave eqLogics for new cmd:
    try {
        $eqs = eqLogic::byType('horoscope');
        foreach ($eqs as $eq) {
            $type = explode('_', $eq->getConfiguration('type_horoscope'), 2)[0];
            if ($eq->getConfiguration('type_horoscope') === 'astro_jour' || $eq->getConfiguration('type_horoscope') === 'sigastra_day') {
                log::add('Freebox_OS', 'debug', '│ ' . (__('Remplacement source', __FILE__)) . $type . ' - ' . (__('Jour par', __FILE__)) . 'astroway.info - ' . (__('Jour', __FILE__)));
                $eq->setConfiguration('type_horoscope', 'APIastroway_daily');
            }
            if ($eq->getConfiguration('type_horoscope') === 'astro_hebdo') {
                log::add('Freebox_OS', 'debug', '│ ' . (__('Remplacement source', __FILE__)) . $type . ' - ' . (__('Hebdomadaire par', __FILE__)) . 'astroway.info - ' . (__('Hebdomadaire', __FILE__)));
                $eq->setConfiguration('type_horoscope', 'APIastroway_weekly');
            }
            if ($eq->getConfiguration('type_horoscope') === 'astro_jour_hebdo') {
                log::add('Freebox_OS', 'debug', '│ ' . (__('Remplacement source', __FILE__)) . $type . ' - ' . (__('Jour et Hebdomadaire par', __FILE__)) . 'astroway.info - ' . (__('Hebdomadaire', __FILE__)));
                $eq->setConfiguration('type_horoscope', 'APIastroway_weekly');
            }
            $eq->save(true);
        }
    } catch (Exception $e) {
        $e = print_r($e, 1);
        log::add('horoscope', 'error', 'horoscope update ERROR : ' . $e);
    }
    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 4/5 :/fg:───▶︎ ' . (__('Création ou mise à jour des variables nécessaire pour le plugin', __FILE__)));
    $Config_KEY = 'horoscope_use_http';
    $Config_value = false;
    $Config = config::byKey($Config_KEY, 'horoscope');
    if (empty($Config)) {
        config::save($Config_KEY, $Config_value, 'horoscope');
    }

    log::add('horoscope', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 5/5 :/fg:───▶︎ ' . (__('Mise à jour des équipements', __FILE__)));
    //message::add('Plugin Horoscope', 'Le flux RSS ne fonctionne plus, le plugin est donc non fonctionnel - désolé');
    foreach (eqLogic::byType('horoscope') as $horoscope) {
        $horoscope->getInformations();
    }
}

function updateLogicalId($eqLogic, $from, $to = null, $SubType = null)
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

function horoscope_remove()
{
    $cron = cron::byClassAndFunction('horoscope', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
}
function removeLogicId($cmdDel)
{
    $eqLogics = eqLogic::byType('horoscope');
    foreach ($eqLogics as $eqLogic) {
        $cmd = $eqLogic->getCmd(null, $cmdDel);
        if (is_object($cmd)) {
            $cmd->remove();
        }
    }
    // Suppression Clef API
    $pluginId = basename(realpath(__DIR__ . '/..'));
    config::remove('api', $pluginId);
    config::remove("api::{$pluginId}::mode");
    config::remove("api::{$pluginId}::restricted");
}
