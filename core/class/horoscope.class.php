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

class horoscope extends eqLogic
{
    /*     * *************************Attributs****************************** */
    public static $_widgetPossibility = array('custom' => true);

    // Signes du zodiaque (configuration signe) et leur nom anglais utilisé par les sites
    const SIGNS = array(
        'belier' => 'aries',
        'taureau' => 'taurus',
        'gemeaux' => 'gemini',
        'cancer' => 'cancer',
        'lion' => 'leo',
        'vierge' => 'virgo',
        'balance' => 'libra',
        'scorpion' => 'scorpio',
        'sagittaire' => 'sagittarius',
        'capricorne' => 'capricorn',
        'verseau' => 'aquarius',
        'poissons' => 'pisces'
    );

    // Types d'horoscope (configuration type_horoscope) : site et adresse (%1$s : signe en anglais, %2$s : langue) ; lang : texte du site dans la langue choisie (configuration lang) ; translate : texte anglais traduit dans la langue choisie
    const TYPES = array(
        'APIastroway_daily' => array('site' => 'Astroway', 'url' => 'https://api.astroway.info/v1/public/horoscope/daily?sign=%1$s&lang=%2$s', 'lang' => true),
        'APIastroway_weekly' => array('site' => 'Astroway', 'url' => 'https://api.astroway.info/v1/public/horoscope/weekly?sign=%1$s&lang=%2$s', 'lang' => true),
        'APIastroway_monthly' => array('site' => 'Astroway', 'url' => 'https://api.astroway.info/v1/public/horoscope/monthly?sign=%1$s&lang=%2$s', 'lang' => true),
        'freehoroscopeapi_daily' => array('site' => 'Freehoroscopeapi', 'url' => 'https://freehoroscopeapi.com/api/v1/get-horoscope/daily?sign=%1$s', 'translate' => true),
        'freehoroscopeapi_weekly' => array('site' => 'Freehoroscopeapi', 'url' => 'https://freehoroscopeapi.com/api/v1/get-horoscope/weekly?sign=%1$s', 'translate' => true),
        'freehoroscopeapi_monthly' => array('site' => 'Freehoroscopeapi', 'url' => 'https://freehoroscopeapi.com/api/v1/get-horoscope/monthly?sign=%1$s', 'translate' => true)
    );

    // Chance du jour (Freehoroscopeapi, gratuit, pour tous les types) : 3 nombres et une couleur par signe, changent à minuit UTC (%s : signe en anglais)
    const LUCKY_URL = 'https://freehoroscopeapi.com/api/v1/lucky?sign=%s';

    // Lune et planète du jour (Astroway, public sans clé, pour tous les types ; %s : langue). Limite du site : 30 requêtes par heure et par IP pour ses adresses publiques :
    // mêmes valeurs pour tous les signes, gardées en cache par jour et par langue (une seule requête par jour pour tous les équipements)
    const MOON_URL = 'https://api.astroway.info/v1/public/moon-phase?lang=%s';
    const PLANET_URL = 'https://api.astroway.info/v1/public/planet-of-day?lang=%s';

    // Sécurité : compteur des requêtes par site (configuration du plugin requestCount) et limites, inférieures à celles des sites, au-delà desquelles le plugin n'envoie plus de requête.
    // Astroway : 30 requêtes par heure et par IP pour ses adresses publiques. MyMemory : quota gratuit d'environ 5 000 caractères par jour. Freehoroscopeapi : sans limite (protection contre une boucle)
    const REQUEST_LIMITS = array(
        'Astroway' => array('hour' => 25, 'day' => 300),
        'Freehoroscopeapi' => array('hour' => 100, 'day' => 500),
        'MyMemory' => array('hour' => 100, 'day' => 300, 'chars' => 4900)
    );
    const REQUEST_HOSTS = array('api.astroway.info' => 'Astroway', 'freehoroscopeapi.com' => 'Freehoroscopeapi', 'api.mymemory.translated.net' => 'MyMemory');

    // Page d'accueil de chaque site (lien Source du widget)
    const SITES = array('Astroway' => 'https://astroway.info', 'Freehoroscopeapi' => 'https://freehoroscopeapi.com', 'MyMemory' => 'https://mymemory.translated.net');

    // Langues de l'horoscope (configuration lang ; vide = langue de Jeedom, français si elle n'est pas dans la liste) : texte Astroway ou traduction MyMemory (Freehoroscope).
    // Une langue inconnue d'Astroway donne un texte en ukrainien : liste fermée
    const LANGS = array('fr', 'en', 'de', 'es', 'it', 'pt', 'nl', 'pl', 'ru', 'uk');

    /*     * ***********************Logs (fonctions identiques dans les plugins rosee, baro, temperature et horoscope)*************************** */
    // Ligne ajoutée au log du plugin (log nommé comme la classe) si le niveau de log du plugin l'accepte
    public static function logAdd($_level, $_message)
    {
        $levels = array('debug' => 100, 'info' => 200, 'notice' => 250, 'warning' => 300, 'error' => 400, 'alert' => 500);
        if (($levels[strtolower((string) $_level)] ?? 400) < log::getLogLevel(__CLASS__)) {
            return;
        }
        log::add(__CLASS__, $_level, (string) $_message);
    }

    // Début d'un bloc du log : ┌── Titre : nom ── (couleur : success, info, warning, danger)
    public static function logStart($_title, $_name = '', $_color = 'success')
    {
        self::logAdd('debug', '┌── :fg-' . $_color . ':' . $_title . ' ::/fg: ' . $_name . ' ──');
    }

    // Ligne d'un bloc du log : | ───▶︎ texte
    public static function logLine($_message)
    {
        self::logAdd('debug', '| ───▶︎ ' . $_message);
    }

    // Fin d'un bloc du log : └──
    public static function logEnd()
    {
        self::logAdd('debug', '└──');
    }


    /*     * ***********************Methode static*************************** */
    // Widget de la commande Signe du zodiaque : image du signe (thèmes clair et sombre)
    public static function templateWidget()
    {
        $tests = array();
        foreach (array_keys(self::SIGNS) as $signe) {
            $img = 'plugins/' . __CLASS__ . '/core/template/img/' . $signe;
            $tests[] = array('operation' => "#value# == '" . $signe . "'", 'state_light' => '<img src=' . $img . '.png>', 'state_dark' => '<img src=' . $img . '_dark.png>');
        }
        return array('info' => array('string' => array('Signe zodiaque' => array(
            'template' => 'tmplmultistate',
            'replace' => array('#_desktop_width_#' => '60'),
            'test' => $tests
        ))));
    }

    // Mise à jour des équipements actifs selon leur auto-actualisation (expression cron) ; l'erreur d'un équipement (déjà ajoutée au log) n'empêche pas la mise à jour des suivants
    public static function cron()
    {
        foreach (eqLogic::byType(__CLASS__, true) as $eqLogic) {
            $autorefresh = trim((string) $eqLogic->getConfiguration('autorefresh'));
            if ($autorefresh === '') {
                continue;
            }
            try {
                $cron = new Cron\CronExpression(checkAndFixCron($autorefresh), new Cron\FieldFactory);
                if (!$cron->isDue()) {
                    continue;
                }
            } catch (Throwable $e) {
                self::logAdd('error', __('Expression cron non valide pour', __FILE__) . ' ' . $eqLogic->getName() . ' : ' . $autorefresh);
                continue;
            }
            self::logAdd('debug', '================= CRON =================');
            try {
                $eqLogic->getInformations();
            } catch (Throwable $e) {
            }
        }
    }

    // Informations ajoutées aux demandes d'aide sur le forum (Community) : équipements, réglages et niveau de log du plugin
    public static function getConfigForCommunity()
    {
        $infos = '<br>```<br>' . __('Détails des équipements', __FILE__) . ' :<br>';
        foreach (eqLogic::byType(__CLASS__) as $eqLogic) {
            $infos .= $eqLogic->getName() . ($eqLogic->getIsEnable() ? '' : ' (' . __('désactivé', __FILE__) . ')');
            $infos .= ' ; ' . __('Signe du zodiaque', __FILE__) . ' [' . $eqLogic->getConfiguration('signe') . ']';
            $infos .= ' ; ' . __('Source et type de l\'horoscope', __FILE__) . ' [' . $eqLogic->getConfiguration('type_horoscope') . ']';
            $infos .= ' ; ' . __('Langue', __FILE__) . ' [' . $eqLogic->getConfiguration('lang') . ']';
            $infos .= ' ; ' . __('Auto-actualisation', __FILE__) . ' [' . $eqLogic->getConfiguration('autorefresh') . ']<br>';
        }
        // Niveau de log du plugin, "défaut" si le plugin suit le niveau général de Jeedom
        $logConfig = config::byKey('log::level::' . __CLASS__);
        $logDefault = is_array($logConfig) && !empty($logConfig['default']);
        // Compteur des requêtes par site : heure en cours, jour en cours, total depuis l'installation
        $count = self::requestCount();
        $infos .= '<br>' . __('Requêtes', __FILE__) . ' :<br>';
        foreach ($count['sites'] as $site => $used) {
            $infos .= $site . ' [' . __('heure', __FILE__) . ' ' . $used['hour'] . '/' . self::REQUEST_LIMITS[$site]['hour'] . ' ; ' . __('jour', __FILE__) . ' ' . $used['day'] . '/' . self::REQUEST_LIMITS[$site]['day'];
            $infos .= (isset(self::REQUEST_LIMITS[$site]['chars']) ? ' ; ' . __('caractères', __FILE__) . ' ' . $used['chars'] . '/' . self::REQUEST_LIMITS[$site]['chars'] : '') . ' ; ' . __('total', __FILE__) . ' ' . $used['total'] . ']<br>';
        }
        $infos .= '<br>' . __('Niveau log', __FILE__) . ' [' . log::convertLogLevel(log::getLogLevel(__CLASS__)) . ($logDefault ? ' - ' . __('défaut', __FILE__) : '') . ']<br>```';
        return $infos;
    }

    /*     * *********************Methode d'instance************************* */
    public function refresh()
    {
        $this->getInformations();
    }

    public function preInsert()
    {
        if ($this->getConfiguration('autorefresh') == '') {
            $this->setConfiguration('autorefresh', '0 5 * * *');
        }
        // Langue de l'horoscope : langue de Jeedom (français si elle n'est pas dans la liste)
        if ($this->getConfiguration('lang') == '') {
            $this->setConfiguration('lang', self::defaultLang());
        }
    }

    public function postInsert() {}

    public function preSave() {}

    public function postSave()
    {
        $type = (string) $this->getConfiguration('type_horoscope');
        if (isset(self::TYPES[$type])) {
            $this->createCommands($type);
        }
        if ($this->getIsEnable()) {
            $this->getInformations();
        }
    }

    public function preUpdate()
    {
        if (!$this->getIsEnable()) return;
        if (!isset(self::SIGNS[(string) $this->getConfiguration('signe')])) {
            $message = __('Le champ "Signe du zodiaque" ne peut être vide pour l\'équipement', __FILE__) . ' ' . $this->getName();
            self::logAdd('error', $message);
            throw new Exception($message);
        }
        if (!isset(self::TYPES[(string) $this->getConfiguration('type_horoscope')])) {
            $message = __('Le champ "type d\'horoscope" ne peut être vide pour l\'équipement', __FILE__) . ' ' . $this->getName();
            self::logAdd('error', $message);
            throw new Exception($message);
        }
    }

    public function postUpdate() {}

    public function preRemove() {}

    public function postRemove() {}

    // Image de l'équipement : image du signe
    public function getImage()
    {
        if ($this->getConfiguration('signe') != '') {
            $filename = 'plugins/' . __CLASS__ . '/core/config/img/' . $this->getConfiguration('signe') . '.png';
            if (file_exists(__DIR__ . '/../../../../' . $filename)) {
                return $filename;
            }
        }
        return 'plugins/' . __CLASS__ . '/plugin_info/' . __CLASS__ . '_icon.png';
    }

    /*  ********************** Widget de l'équipement (Dashboard et mobile) *************************** */
    // Élément de chaque signe (couleurs du widget et des images) : feu, terre, air, eau
    const ELEMENTS = array(
        'belier' => 'feu', 'lion' => 'feu', 'sagittaire' => 'feu',
        'taureau' => 'terre', 'vierge' => 'terre', 'capricorne' => 'terre',
        'gemeaux' => 'air', 'balance' => 'air', 'verseau' => 'air',
        'cancer' => 'eau', 'scorpion' => 'eau', 'poissons' => 'eau'
    );

    // Dates de chaque signe : jour et mois de début, jour et mois de fin
    const SIGN_DATES = array(
        'belier' => array(21, 3, 19, 4), 'taureau' => array(20, 4, 20, 5), 'gemeaux' => array(21, 5, 20, 6),
        'cancer' => array(21, 6, 22, 7), 'lion' => array(23, 7, 22, 8), 'vierge' => array(23, 8, 22, 9),
        'balance' => array(23, 9, 22, 10), 'scorpion' => array(23, 10, 21, 11), 'sagittaire' => array(22, 11, 21, 12),
        'capricorne' => array(22, 12, 19, 1), 'verseau' => array(20, 1, 18, 2), 'poissons' => array(19, 2, 20, 3)
    );

    // Widget du plugin si l'option "Template de widget" de l'équipement est active (configuration avancée du core : display widgetTmpl) et que le signe est connu
    public function toHtml($_version = 'dashboard')
    {
        $version = jeedom::versionAlias($_version);
        $signe = (string) $this->getConfiguration('signe');
        if ($this->getDisplay('widgetTmpl', 1) != 1 || !in_array($version, array('dashboard', 'mobile'), true) || !isset(self::SIGNS[$signe])) {
            return parent::toHtml($_version);
        }
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        // Version du style (date du fichier) : le navigateur charge le nouveau CSS après une mise à jour
        $replace['#hrw_css#'] = 'plugins/' . __CLASS__ . '/desktop/css/horoscope_widget.css?v=' . (int) @filemtime(__DIR__ . '/../../desktop/css/horoscope_widget.css');
        $replace['#hrw_element#'] = self::ELEMENTS[$signe];
        $refresh = $this->getCmd('action', 'refresh');
        $replace['#refresh_id#'] = is_object($refresh) ? $refresh->getId() : '';
        // Données du widget en JSON (# remplacé : pas de confusion avec les #clés# des templates)
        $data = str_replace('#', '\\u0023', json_encode($this->widgetData($signe), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $replace['#hrw_data#'] = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic_horoscope', __CLASS__)));
    }

    // Données du widget : signe (nom, dates, élément, image), période, date, texte (et traduction), site
    private function widgetData($_signe)
    {
        $type = (string) $this->getConfiguration('type_horoscope');
        $site = self::TYPES[$type]['site'] ?? '';
        // Référence d'une info : id et valeur ; null si la commande n'existe pas
        $ref = function ($_logicalId) {
            $cmd = $this->getCmd('info', $_logicalId);
            return is_object($cmd) ? array('id' => $cmd->getId(), 'value' => trim((string) $cmd->execCmd())) : null;
        };
        // Référence d'une info visible (null si la commande est masquée ou n'existe pas)
        $visible = function ($_logicalId) use ($ref) {
            $cmd = $this->getCmd('info', $_logicalId);
            return (is_object($cmd) && $cmd->getIsVisible() == 1) ? $ref($_logicalId) : null;
        };
        $names = array(
            'belier' => __('Bélier', __FILE__), 'taureau' => __('Taureau', __FILE__), 'gemeaux' => __('Gémeaux', __FILE__),
            'cancer' => __('Cancer', __FILE__), 'lion' => __('Lion', __FILE__), 'vierge' => __('Vierge', __FILE__),
            'balance' => __('Balance', __FILE__), 'scorpion' => __('Scorpion', __FILE__), 'sagittaire' => __('Sagittaire', __FILE__),
            'capricorne' => __('Capricorne', __FILE__), 'verseau' => __('Verseau', __FILE__), 'poissons' => __('Poissons', __FILE__)
        );
        $elements = array(
            'feu' => array(__('Feu', __FILE__), 'fas fa-fire'),
            'terre' => array(__('Terre', __FILE__), 'fas fa-mountain'),
            'air' => array(__('Air', __FILE__), 'fas fa-wind'),
            'eau' => array(__('Eau', __FILE__), 'fas fa-tint')
        );
        $months = explode(',', __('janvier,février,mars,avril,mai,juin,juillet,août,septembre,octobre,novembre,décembre', __FILE__));
        $dates = self::SIGN_DATES[$_signe];
        $element = self::ELEMENTS[$_signe];
        // Période selon le type d'horoscope (fin du type : daily / day, weekly, monthly)
        if (preg_match('/_(weekly)$/', $type)) {
            $period = __('Horoscope de la semaine', __FILE__);
        } elseif (preg_match('/_(monthly)$/', $type)) {
            $period = __('Horoscope du mois', __FILE__);
        } else {
            $period = __('Horoscope du jour', __FILE__);
        }
        return array(
            'sign' => array(
                'name' => $names[$_signe],
                'dates' => $dates[0] . ' ' . ($months[$dates[1] - 1] ?? '') . ' - ' . $dates[2] . ' ' . ($months[$dates[3] - 1] ?? ''),
                'elementName' => $elements[$element][0],
                'elementIcon' => $elements[$element][1],
                'img' => 'plugins/' . __CLASS__ . '/core/template/img/' . $_signe
            ),
            'period' => $period,
            'date' => $ref('date'),
            'text' => $ref('horoscope'),
            'fr' => $ref('horoscope_FR'),
            // Chance du jour (commandes visibles)
            'lucky' => array(
                'numbers' => $visible('lucky_numbers'),
                'color' => $visible('lucky_color'),
                'hex' => $ref('lucky_color_hex')
            ),
            // Lune et planète du jour (commandes visibles ; pourcentage éclairé et phase 0 à 1 pour le dessin de la Lune)
            'moon' => array(
                'phase' => $visible('moon_phase'),
                'illumination' => $ref('moon_illumination'),
                'value' => $ref('moon_phase_value'),
                'sign' => $visible('moon_sign'),
                'meaning' => $visible('moon_meaning'),
                'nextFull' => $visible('moon_next_full'),
                'nextNew' => $visible('moon_next_new'),
                'planet' => $visible('planet_day')
            ),
            'credits' => $this->widgetCredits($site),
            'txt' => array(
                'element' => __('Élément', __FILE__),
                'more' => __('Lire la suite', __FILE__),
                'less' => __('Réduire', __FILE__),
                'original' => __('Texte original', __FILE__),
                'translation' => __('Traduction', __FILE__),
                'empty' => __('Aucun horoscope pour le moment', __FILE__),
                'source' => __('Source', __FILE__),
                'lucky' => __('Chance du jour', __FILE__),
                'numbers' => __('Nombres de chance', __FILE__),
                'color' => __('Couleur de chance', __FILE__),
                'moon' => __('Lune', __FILE__),
                'moonSign' => __('Lune en %s', __FILE__),
                'illumination' => __('Partie éclairée', __FILE__),
                'nextFull' => __('Pleine lune', __FILE__),
                'nextNew' => __('Nouvelle lune', __FILE__),
                'planet' => __('Planète du jour', __FILE__)
            )
        );
    }

    // Sources du widget (liens) : site de l'horoscope, puis mentions demandées par les sites des autres données (chance du jour, Lune et planète du jour)
    private function widgetCredits($_site)
    {
        $credits = array();
        if ($_site !== '') {
            $credits[] = array('label' => $_site, 'url' => self::SITES[$_site] ?? '');
        }
        if ($_site != 'Freehoroscopeapi' && is_object($this->getCmd('info', 'lucky_numbers'))) {
            $credits[] = array('label' => 'Powered by FreeHoroscopeAPI', 'url' => 'https://freehoroscopeapi.com');
        }
        if ($_site != 'Astroway' && (is_object($this->getCmd('info', 'moon_phase')) || is_object($this->getCmd('info', 'planet_day')))) {
            $credits[] = array('label' => 'Powered by astroway.api', 'url' => 'https://api.astroway.info');
        }
        return $credits;
    }

    /*  ********************** Création des commandes (fonctions identiques dans les plugins rosee, baro, temperature et horoscope) *************************** */
    // Crée les commandes du fichier core/config/json/cmd/<plugin>.json prévues pour le type de calcul $_calcul, dans l'ordre du fichier.
    // $_values : %clé% du fichier remplacé par la valeur ; $_skip : logicalId des commandes à ne pas créer.
    // Création seulement : une commande existante (réglages de l'utilisateur) n'est pas modifiée.
    public function createCommands($_calcul, $_values = array(), $_skip = array())
    {
        $path = dirname(__DIR__) . '/config/json/cmd/' . __CLASS__ . '.json';
        $content = translate::exec((string) @file_get_contents($path), $path);
        foreach ($_values as $key => $value) {
            $content = str_replace('%' . $key . '%', substr(json_encode((string) $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1), $content);
        }
        // Commentaires (lignes //) puis virgules en fin de liste retirés : JSON standard
        $json = json_decode(preg_replace('/,(\s*[}\]])/', '$1', preg_replace('#^\s*//.*$#m', '', $content)), true);
        if (!is_array($json) || !isset($json['commands']) || !is_array($json['commands'])) {
            self::logAdd('error', __('Fichier de description des commandes illisible', __FILE__) . ' : core/config/json/cmd/' . __CLASS__ . '.json');
            return;
        }
        $started = false;
        $order = 0;
        foreach ($json['commands'] as $command) {
            $plugin = (isset($command[__CLASS__]) && is_array($command[__CLASS__])) ? $command[__CLASS__] : array();
            if (!in_array($_calcul, $plugin['calculs'] ?? array(), true)) {
                continue;
            }
            if (isset($plugin['variant_cmd'][$_calcul]) && is_array($plugin['variant_cmd'][$_calcul])) {
                $command = array_replace_recursive($command, $plugin['variant_cmd'][$_calcul]);
            }
            $currentOrder = $order++;
            if (empty($command['logicalId']) || in_array($command['logicalId'], $_skip, true) || is_object($this->getCmd(null, $command['logicalId']))) {
                continue;
            }
            if (!$started) {
                self::logStart(__('Création des commandes', __FILE__), $this->getName(), 'info');
                $started = true;
            }
            $this->createCmd($command, $currentOrder);
        }
        if ($this->createRefreshCmd($started)) {
            $started = true;
        }
        if ($started) {
            self::logEnd();
        }
    }

    // Crée une commande décrite dans le fichier JSON (clés du fichier : voir son en-tête)
    private function createCmd($_command, $_order)
    {
        // Valeur absente ou vide : null (réglage par défaut de Jeedom)
        $get = function ($_src, $_key) {
            return (is_array($_src) && isset($_src[$_key]) && $_src[$_key] !== '') ? $_src[$_key] : null;
        };
        $display = $_command['display'] ?? array();
        $config = $_command['configuration'] ?? array();
        $class = __CLASS__ . 'Cmd';
        $cmd = new $class();
        $cmd->setEqLogic_id($this->getId());
        $cmd->setLogicalId($_command['logicalId']);
        $cmd->setName($get($_command, 'name') ?? $_command['logicalId']);
        $cmd->setType($get($_command, 'type') ?? 'info');
        $cmd->setSubType($get($_command, 'subtype') ?? 'binary');
        $template = $get($_command, 'template');
        if ($template !== null) {
            $cmd->setTemplate('dashboard', $template);
            $cmd->setTemplate('mobile', $template);
        }
        if (in_array($cmd->getSubType(), array('numeric', 'slider'), true)) {
            if ($get($_command, 'unit') !== null) {
                $cmd->setUnite($_command['unit']);
            }
            if ($get($config, 'min') !== null) {
                $cmd->setConfiguration('minValue', $config['min']);
            }
            if ($get($config, 'max') !== null) {
                $cmd->setConfiguration('maxValue', $config['max']);
            }
        }
        $cmd->setIsVisible(($_command['visible'] ?? true) ? 1 : 0);
        $cmd->setIsHistorized(!empty($_command['historized']) ? 1 : 0);
        if ($get($display, 'icon') !== null) {
            $cmd->setDisplay('icon', '<i class="' . $display['icon'] . '"></i>');
        }
        if (!empty($display['lineBefore'])) {
            $cmd->setDisplay('forceReturnLineBefore', 1);
        }
        if (!empty($display['iconName'])) {
            $cmd->setDisplay('showIconAndNamedashboard', 1);
        }
        if (!empty($display['hideName'])) {
            $cmd->setDisplay('showNameOndashboard', 0);
        }
        // Statistiques (case "Afficher les statistiques", Dashboard et mobile) : commande historisée seulement (sinon remises à 0 par le core)
        if (!empty($display['stats']) && $cmd->getIsHistorized() == 1) {
            $cmd->setDisplay('showStatsOndashboard', 1);
            $cmd->setDisplay('showStatsOnmobile', 1);
        }
        if ($get($config, 'calcul') !== null) {
            $cmd->setConfiguration('calculValueOffset', $config['calcul']);
        }
        if ($get($config, 'historizeRound') !== null) {
            $cmd->setConfiguration('historizeRound', $config['historizeRound']);
        }
        if ($get($_command, 'generic_type') !== null) {
            $cmd->setGeneric_type($_command['generic_type']);
        }
        if (!empty($config['repeat']) && $cmd->getType() == 'info') {
            $cmd->setConfiguration('repeatEventManagement', 'never');
        }
        $cmd->setOrder($_order);
        $cmd->save();
        self::logAdd('debug', '| :fg-info:' . __('Création Commande', __FILE__) . ' : :/fg:' . $cmd->getName() . ' ── ' . __('Type / SubType', __FILE__) . ' : ' . $cmd->getType() . '/' . $cmd->getSubType() . ' ── LogicalID : ' . $cmd->getLogicalId() . ' ── Template : ' . $template . ' ── ' . __('Type de générique', __FILE__) . ' : ' . $cmd->getGeneric_type() . ' ── ' . __('Ordre', __FILE__) . ' : ' . $_order);
    }

    // Commande Rafraichir, créée une seule fois (une ancienne commande nommée Rafraichir, sans logicalId, est conservée)
    // Renvoie true si la commande a été créée ; $_started : bloc de log déjà ouvert
    private function createRefreshCmd($_started)
    {
        if (is_object($this->getCmd(null, 'refresh')) || is_object(cmd::byEqLogicIdCmdName($this->getId(), __('Rafraichir', __FILE__)))) {
            return false;
        }
        if (!$_started) {
            self::logStart(__('Création des commandes', __FILE__), $this->getName(), 'info');
        }
        $class = __CLASS__ . 'Cmd';
        $refresh = new $class();
        $refresh->setEqLogic_id($this->getId());
        $refresh->setLogicalId('refresh');
        $refresh->setName(__('Rafraichir', __FILE__));
        $refresh->setType('action');
        $refresh->setSubType('other');
        $refresh->setIsVisible(1);
        $refresh->save();
        self::logAdd('debug', '| :fg-info:' . __('Création Commande', __FILE__) . ' : :/fg:' . $refresh->getName() . ' ── ' . __('Type / SubType', __FILE__) . ' : action/other ── LogicalID : refresh');
        return true;
    }


    /*  **********************Getteur Setteur*************************** */
    // Récupération de l'horoscope et mise à jour des commandes ; une erreur est ajoutée au log puis renvoyée (message affiché à l'utilisateur)
    public function getInformations()
    {
        if (!$this->getIsEnable()) return;
        try {
            $this->updateValues();
        } catch (Throwable $e) {
            self::logAdd('error', $e->getMessage());
            throw $e;
        }
    }

    private function updateValues()
    {
        $signe = (string) $this->getConfiguration('signe');
        $type = (string) $this->getConfiguration('type_horoscope');
        self::logStart(__('Mise à jour', __FILE__), $this->getName() . ' (' . $this->getHumanName() . ')');
        if (!isset(self::SIGNS[$signe])) {
            throw new Exception(__('Le champ "Signe du zodiaque" ne peut être vide pour l\'équipement', __FILE__) . ' ' . $this->getName());
        }
        if (!isset(self::TYPES[$type])) {
            throw new Exception(__('Le champ "type d\'horoscope" ne peut être vide pour l\'équipement', __FILE__) . ' ' . $this->getName());
        }
        $source = self::TYPES[$type];
        self::logLine(__('Signe du zodiaque', __FILE__) . ' : ' . $signe);
        self::logLine(__('Source et type de l\'horoscope', __FILE__) . ' : ' . $type);
        self::logEnd();

        /*  ********************** Horoscope du site *************************** */
        self::logStart(__('Info requête directe pour l\'horoscope', __FILE__), $source['site'], 'info');
        $lang = (!empty($source['lang']) || !empty($source['translate'])) ? $this->horoscopeLang() : '';
        if ($lang !== '') {
            self::logLine(__('Langue', __FILE__) . ' : ' . $lang);
        }
        $url = sprintf($source['url'], urlencode(self::SIGNS[$signe]), $lang);
        $result = self::cachedRequest($source['site'], $url, 900);
        $values = self::readApi($result, $source['site']);
        $values['signe'] = $signe;
        $values['url'] = $url;
        self::logEnd();

        /*  ********************** Traduction dans la langue choisie (texte en anglais) *************************** */
        if (!empty($source['translate'])) {
            self::logStart(__('Traduction', __FILE__), $this->getName() . ' (en → ' . $lang . ')', 'info');
            if ($lang == 'en') {
                // Anglais : texte du site sans traduction (commande traduite = texte anglais)
                $values['horoscope_FR'] = $values['horoscope'];
                self::logLine(__('Texte déjà en anglais, pas de traduction', __FILE__));
            } else {
                // Texte déjà traduit dans cette langue (cache de translateTo) : aucune requête
                $values['horoscope_FR'] = self::translateTo($values['horoscope'], $lang);
            }
            self::logEnd();
        }

        /*  ********************** Chance du jour (Freehoroscopeapi) *************************** */
        // Seulement si l'équipement a la commande ; une erreur n'empêche pas la mise à jour de l'horoscope
        if (is_object($this->getCmd('info', 'lucky_numbers'))) {
            self::logStart(__('Chance du jour', __FILE__), 'Freehoroscopeapi', 'info');
            try {
                // Mêmes valeurs toute la journée (minuit UTC) pour un signe : cache jusqu'à minuit UTC
                $lucky = self::cachedRequest('Freehoroscopeapi', sprintf(self::LUCKY_URL, urlencode(self::SIGNS[$signe])), max(60, 86400 - (time() % 86400)));
                $values = array_merge($values, self::readLucky($lucky, $lang));
            } catch (Throwable $e) {
                self::logAdd('warning', __('Chance du jour indisponible', __FILE__) . ' : ' . $e->getMessage());
            }
            self::logEnd();
        }

        /*  ********************** Lune et planète du jour (Astroway) *************************** */
        // Seulement si l'équipement a les commandes ; une erreur n'empêche pas la mise à jour de l'horoscope
        if (is_object($this->getCmd('info', 'moon_phase'))) {
            self::logStart(__('Lune', __FILE__), 'Astroway', 'info');
            try {
                $values = array_merge($values, self::readMoon(self::publicDaily('moon', self::MOON_URL, $lang)));
            } catch (Throwable $e) {
                self::logAdd('warning', __('Lune indisponible', __FILE__) . ' : ' . $e->getMessage());
            }
            self::logEnd();
        }
        if (is_object($this->getCmd('info', 'planet_day'))) {
            self::logStart(__('Planète du jour', __FILE__), 'Astroway', 'info');
            try {
                $planet = self::publicDaily('planet', self::PLANET_URL, $lang);
                $values['planet_day'] = (string) ($planet['data']['localized']['planet'] ?? ($planet['data']['planet'] ?? ''));
            } catch (Throwable $e) {
                self::logAdd('warning', __('Planète du jour indisponible', __FILE__) . ' : ' . $e->getMessage());
            }
            self::logEnd();
        }

        /*  ********************** Mise à jour des commandes *************************** */
        self::logStart(__('Mise à jour des valeurs', __FILE__), $this->getName(), 'info');
        foreach ($values as $logicalId => $value) {
            $cmd = $this->getCmd('info', $logicalId);
            if (!is_object($cmd)) {
                continue;
            }
            $this->checkAndUpdateCmd($cmd, $value);
            self::logAdd('debug', '| :fg-info:───▶︎ ' . $cmd->getName() . ' ::/fg: ' . $value);
        }
        self::logEnd();
    }

    // Langue de Jeedom si elle est dans la liste des langues de l'horoscope, sinon français (langue d'un nouvel équipement, présélectionnée dans la page de l'équipement)
    public static function defaultLang()
    {
        $lang = substr((string) config::byKey('language', 'core', 'fr_FR'), 0, 2);
        return in_array($lang, self::LANGS, true) ? $lang : 'fr';
    }

    // Langue de l'horoscope : choix de l'équipement, sinon langue par défaut (defaultLang)
    private function horoscopeLang()
    {
        $lang = (string) $this->getConfiguration('lang');
        return in_array($lang, self::LANGS, true) ? $lang : self::defaultLang();
    }

    /*  ********************** Sites de l'horoscope *************************** */
    // Compteur des requêtes (configuration du plugin requestCount) : pour chaque site, requêtes de l'heure et du jour en cours (heure de Jeedom), caractères traduits du jour (MyMemory), total
    public static function requestCount()
    {
        $saved = config::byKey('requestCount', __CLASS__, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        $day = date('Y-m-d');
        $hour = date('Y-m-d H');
        $sameDay = (($saved['day'] ?? '') === $day);
        $sameHour = (($saved['hour'] ?? '') === $hour);
        $count = array('day' => $day, 'hour' => $hour, 'sites' => array());
        foreach (array_keys(self::REQUEST_LIMITS) as $site) {
            $used = $saved['sites'][$site] ?? array();
            $count['sites'][$site] = array(
                'hour' => $sameHour ? (int) ($used['hour'] ?? 0) : 0,
                'day' => $sameDay ? (int) ($used['day'] ?? 0) : 0,
                'chars' => $sameDay ? (int) ($used['chars'] ?? 0) : 0,
                'total' => (int) ($used['total'] ?? 0)
            );
        }
        return $count;
    }

    // Requête GET avec com_http (core Jeedom) : réponse (false en cas d'erreur cURL ou de limite de sécurité atteinte), code HTTP et message d'erreur.
    // Requête vers un site connu (REQUEST_HOSTS) : refusée si une limite de sécurité est atteinte, sinon comptée
    private static function httpGet($_url, $_headers)
    {
        $site = self::REQUEST_HOSTS[strtolower((string) parse_url($_url, PHP_URL_HOST))] ?? '';
        if ($site !== '') {
            $chars = 0;
            if ($site == 'MyMemory') {
                parse_str((string) parse_url($_url, PHP_URL_QUERY), $query);
                $chars = mb_strlen((string) ($query['q'] ?? ''));
            }
            $count = self::requestCount();
            $used = $count['sites'][$site];
            $limit = self::REQUEST_LIMITS[$site];
            $status = $site . ' : ' . __('heure', __FILE__) . ' %s/' . $limit['hour'] . ', ' . __('jour', __FILE__) . ' %s/' . $limit['day'] . (isset($limit['chars']) ? ', ' . __('caractères', __FILE__) . ' %s/' . $limit['chars'] : '');
            if ($used['hour'] >= $limit['hour'] || $used['day'] >= $limit['day'] || (isset($limit['chars']) && $used['chars'] + $chars > $limit['chars'])) {
                return array('body' => false, 'code' => 0, 'limit' => true,
                    'error' => __('Limite de sécurité des requêtes atteinte', __FILE__) . ' (' . sprintf($status, $used['hour'], $used['day'], $used['chars']) . ')');
            }
            $count['sites'][$site]['hour']++;
            $count['sites'][$site]['day']++;
            $count['sites'][$site]['chars'] += $chars;
            $count['sites'][$site]['total']++;
            config::save('requestCount', $count, __CLASS__);
            $used = $count['sites'][$site];
            self::logLine(__('Requêtes', __FILE__) . ' ' . sprintf($status, $used['hour'], $used['day'], $used['chars']));
        }
        $http = new com_http($_url);
        $http->setNoSslCheck(false);
        $http->setUserAgent('Jeedom Horoscope Plugin');
        $http->setHeader(array_merge(array('Connection: close'), $_headers));
        $http->setCURLOPT(array(
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
        ));
        try {
            return array('body' => $http->exec(20, 2), 'code' => (int) $http->getHttpCode(), 'error' => '');
        } catch (Throwable $e) {
            return array('body' => false, 'code' => (int) $http->getHttpCode(), 'error' => $e->getMessage());
        }
    }

    // Réponse JSON du site $_site à l'adresse $_url ; exception si le site ne répond pas correctement
    private static function request($_site, $_url)
    {
        $response = self::httpGet($_url, array('Accept: application/json', 'Accept-Language: fr-FR,fr;q=0.9'));
        if (!empty($response['limit'])) {
            throw new Exception($response['error']);
        }
        self::logLine(__('URL', __FILE__) . ' : ' . $_url . ' ── ' . __('Code HTTP', __FILE__) . ' : ' . $response['code']);
        if ($response['body'] === false) {
            throw new Exception(__('Erreur cURL', __FILE__) . ' : ' . $response['error'] . ' (' . $_site . ')');
        }
        if ($response['code'] >= 300 && $response['code'] < 400) {
            throw new Exception(__('Redirection détectée - Code HTTP', __FILE__) . ' : ' . $response['code'] . ' (' . $_site . ')');
        }
        if ($response['code'] === 429) {
            throw new Exception(__('Erreur Quota - Code HTTP', __FILE__) . ' : ' . $response['code'] . ' (' . $_site . ')');
        }
        if ($response['code'] != 200) {
            // Message d'erreur renvoyé par le site (JSON : message ou error), ajouté à l'erreur
            $error = json_decode((string) $response['body'], true);
            $detail = is_array($error) ? trim((string) ($error['message'] ?? (is_string($error['error'] ?? null) ? $error['error'] : ''))) : '';
            throw new Exception(__('Erreur HTTP - Code HTTP', __FILE__) . ' : ' . $response['code'] . ' (' . $_site . ')' . (($detail !== '') ? ' : ' . $detail : ''));
        }
        self::logLine('[JSON] : ' . str_replace(array("\r", "\n"), '', (string) $response['body']));
        $result = json_decode((string) $response['body'], true);
        if (!is_array($result)) {
            throw new Exception(__('Données indisponibles', __FILE__) . ' (' . $_site . ')');
        }
        self::logLine(':fg-success:' . __('Texte récupéré avec succès', __FILE__) . ':/fg:');
        return $result;
    }

    // Réponse JSON du site $_site gardée en cache $_ttl secondes : une seule requête pour plusieurs équipements (même signe, même type) ou des sauvegardes rapprochées.
    // Une erreur n'est jamais gardée en cache : la requête suivante interroge de nouveau le site
    private static function cachedRequest($_site, $_url, $_ttl)
    {
        $key = __CLASS__ . '::request::' . md5($_url);
        $cached = cache::byKey($key)->getValue('');
        if (is_array($cached)) {
            self::logLine(__('Réponse déjà récupérée (cache)', __FILE__) . ' : ' . $_url);
            return $cached;
        }
        $result = self::request($_site, $_url);
        cache::set($key, $result, $_ttl);
        return $result;
    }

    // Astroway et Freehoroscopeapi : date et texte de l'horoscope
    private static function readApi($_result, $_site)
    {
        if (!isset($_result['data']['horoscope'])) {
            throw new Exception(__('Données indisponibles', __FILE__) . ' (' . $_site . ')');
        }
        $data = $_result['data'];
        return array(
            'date' => isset($data['date']) ? date('d-m-Y', strtotime($data['date'])) : date('d-m-Y'),
            'horoscope' => (string) $data['horoscope']
        );
    }

    // Réponse d'une adresse publique Astroway (Lune, planète du jour), gardée en cache pour la journée et la langue : une seule requête par jour pour tous les équipements
    private static function publicDaily($_name, $_url, $_lang)
    {
        $lang = in_array($_lang, self::LANGS, true) ? $_lang : 'fr';
        $key = __CLASS__ . '::' . $_name . '::' . $lang . '::' . date('Y-m-d');
        $cached = cache::byKey($key)->getValue('');
        if (is_array($cached) && !empty($cached['ok'])) {
            self::logLine(__('Valeurs du jour déjà récupérées (cache)', __FILE__));
            return $cached;
        }
        $result = self::request('Astroway', sprintf($_url, $lang));
        if (empty($result['ok']) || !isset($result['data'])) {
            throw new Exception(__('Données indisponibles', __FILE__) . ' (Astroway)');
        }
        cache::set($key, $result, 86400);
        return $result;
    }

    // Lune : phase (nom traduit), partie éclairée (%), phase de 0 à 1 (0 : nouvelle lune, 0,5 : pleine lune), signe de la Lune, signification, prochaines pleine et nouvelle lunes (heure de Jeedom)
    private static function readMoon($_result)
    {
        $data = $_result['data'];
        $local = $data['localized'] ?? array();
        $date = function ($_iso) {
            $time = strtotime((string) $_iso);
            return ($time === false) ? '' : date('d/m/Y H:i', $time);
        };
        return array(
            'moon_phase' => (string) ($local['phaseName'] ?? ($data['phaseName'] ?? '')),
            'moon_illumination' => isset($data['illuminationPercent']) ? round((float) $data['illuminationPercent']) : '',
            'moon_phase_value' => isset($data['phase']) ? round((float) $data['phase'], 3) : '',
            'moon_sign' => (string) ($local['moonSign'] ?? ($data['moonSign'] ?? '')),
            'moon_meaning' => (string) ($local['meaning'] ?? ($data['meaning'] ?? '')),
            'moon_next_full' => $date($data['next']['fullMoon'] ?? ''),
            'moon_next_new' => $date($data['next']['newMoon'] ?? '')
        );
    }

    // Chance du jour : nombres (texte "5, 18, 42"), nom de la couleur dans la langue $_lang, code couleur (#RRGGBB)
    private static function readLucky($_result, $_lang)
    {
        $data = $_result['data'] ?? array();
        $numbers = array_map('intval', array_filter((array) ($data['lucky_numbers'] ?? array()), 'is_numeric'));
        if (empty($numbers)) {
            throw new Exception(__('Données indisponibles', __FILE__) . ' (Freehoroscopeapi)');
        }
        $hex = (string) ($data['lucky_color']['hex'] ?? '');
        return array(
            'lucky_numbers' => implode(', ', $numbers),
            'lucky_color' => self::colorName((string) ($data['lucky_color']['name'] ?? ''), $_lang),
            'lucky_color_hex' => preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) ? strtoupper($hex) : ''
        );
    }

    // Nom de la couleur (anglais) traduit dans la langue $_lang (cache de translateTo : une seule requête par couleur et par langue)
    private static function colorName($_name, $_lang)
    {
        if ($_name === '' || $_lang === '' || $_lang == 'en') {
            return $_name;
        }
        return self::translateTo($_name, $_lang);
    }

    // Traduction du texte $_text (langue $_from) dans la langue $_to (service gratuit MyMemory, morceaux de 450 caractères au plus) ; texte d'origine si la traduction est impossible.
    // Seule fonction qui limite les traductions : chaque morceau traduit est gardé en cache 31 jours (clé : langues et texte du morceau), pour tous les équipements.
    // Texte identique (même équipement ou autre équipement, horoscope du mois compris) : aucune requête ; nouvelle langue : nouvelle traduction ; traduction ratée : jamais gardée, donc refaite
    private static function translateTo($_text, $_to, $_from = 'en')
    {
        if (trim($_text) === '') {
            return '';
        }
        $parts = array();
        $rest = $_text;
        while ($rest !== '') {
            if (mb_strlen($rest) <= 450) {
                $parts[] = $rest;
                break;
            }
            $position = mb_strrpos(mb_substr($rest, 0, 450), ' ');
            if ($position === false || $position === 0) {
                $position = 450;
            }
            $parts[] = mb_substr($rest, 0, $position);
            $rest = ltrim(mb_substr($rest, $position));
        }
        $translation = array();
        $requests = 0;
        foreach ($parts as $part) {
            // Morceau déjà traduit (même texte pour plusieurs équipements, ou traduction précédente interrompue) : pas de requête
            $cacheKey = __CLASS__ . '::translation::' . $_from . '::' . $_to . '::' . md5($part);
            $cached = cache::byKey($cacheKey)->getValue('');
            if (is_string($cached) && $cached !== '') {
                $translation[] = $cached;
                continue;
            }
            // Quota gratuit atteint lors d'une traduction précédente : aucune requête avant l'heure de reprise indiquée par MyMemory
            $blockedUntil = (int) cache::byKey(__CLASS__ . '::translationBlocked')->getValue(0);
            if ($blockedUntil > time()) {
                self::logAdd('warning', 'MyMemory : ' . __('Quota gratuit atteint, prochaine traduction possible à', __FILE__) . ' ' . date('H:i', $blockedUntil) . '. ' . __('Texte original conservé', __FILE__));
                return $_text;
            }
            $requests++;
            $response = self::httpGet('https://api.mymemory.translated.net/get?' . http_build_query(array('q' => $part, 'langpair' => $_from . '|' . $_to)), array('Accept: application/json'));
            if ($response['body'] === false) {
                self::logAdd('warning', __('Erreur lors de la traduction', __FILE__) . ' : ' . $response['error']);
                return $_text;
            }
            $result = json_decode((string) $response['body'], true);
            // Quota gratuit atteint : code HTTP ou statut de la réponse 429, délai avant la prochaine traduction dans le message
            if ($response['code'] === 429 || (is_array($result) && (int) ($result['responseStatus'] ?? 0) === 429)) {
                $message = is_array($result) ? (string) ($result['responseData']['translatedText'] ?? '') : '';
                if (preg_match('/NEXT AVAILABLE IN\s+(\d+)\s+HOURS?\s+(\d+)\s+MINUTES?\s+(\d+)\s+SECONDS?/i', $message, $matches)) {
                    $delay = (int) $matches[1] * 3600 + (int) $matches[2] * 60 + (int) $matches[3];
                    self::logAdd('warning', 'MyMemory : ' . __('Quota gratuit atteint. Prochaine disponibilité dans', __FILE__) . ' ' . (int) $matches[1] . ' h ' . (int) $matches[2] . ' min ' . (int) $matches[3] . ' s. ' . __('Texte original conservé', __FILE__));
                } else {
                    // Délai inconnu : nouvel essai dans une heure
                    $delay = 3600;
                    self::logAdd('warning', 'MyMemory : ' . __('Quota gratuit de traduction atteint. Texte original conservé', __FILE__));
                }
                // Plus aucune requête de traduction (tous équipements) jusqu'à la fin du délai
                $delay = max(60, $delay);
                cache::set(__CLASS__ . '::translationBlocked', time() + $delay, $delay);
                return $_text;
            }
            $text = is_array($result) ? ($result['responseData']['translatedText'] ?? null) : null;
            if (!is_string($text) || trim($text) === '') {
                self::logAdd('warning', __('Traduction impossible', __FILE__));
                return $_text;
            }
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Morceau traduit gardé 31 jours
            cache::set($cacheKey, $text, 31 * 86400);
            $translation[] = $text;
        }
        if ($requests === 0) {
            self::logLine(__('Valeur identique, pas de traduction afin de limiter la consommation des quotas', __FILE__));
        } else {
            self::logLine(':fg-success:' . __('Traduction terminée', __FILE__) . ':/fg: ' . __('en', __FILE__) . ' ' . count($parts) . ' ' . __('morceau(x)', __FILE__) . ' (' . __('requêtes', __FILE__) . ' : ' . $requests . ')');
        }
        return implode(' ', $translation);
    }
}

class horoscopeCmd extends cmd
{
    /*     * *************************Attributs****************************** */

    /*     * ***********************Methode static*************************** */

    /*     * *********************Methode d'instance************************* */
    public function dontRemoveCmd()
    {
        return $this->getLogicalId() == 'refresh';
    }

    public function execute($_options = null)
    {
        $eqLogic = $this->getEqLogic();
        if (!is_object($eqLogic)) {
            return;
        }
        if ($this->getLogicalId() == 'refresh') {
            $eqLogic::logAdd('debug', ' ─────────▶︎ ' . __('Début de l\'actualisation manuelle', __FILE__));
            $eqLogic->getInformations();
            $eqLogic::logAdd('debug', ' ─────────▶︎ ' . __('Fin de l\'actualisation manuelle', __FILE__));
            return;
        }
        $eqLogic::logAdd('debug', '| [WARNING] ' . __('Pas d\'action pour la commande exécutée', __FILE__) . ' : ' . $this->getLogicalId());
    }
}
