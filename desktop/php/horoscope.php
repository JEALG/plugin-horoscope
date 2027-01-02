<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
// Déclaration des variables obligatoires
$plugin = plugin::byId('horoscope');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<div class="row row-overflow">
    <!-- Page d'accueil du plugin -->
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <!-- Boutons de gestion du plugin -->
        <div class="eqLogicThumbnailContainer">
            <div class="cursor eqLogicAction logoPrimary" data-action="add">
                <i class="fas fa-plus-circle"></i>
                <br />
                <span>{{Ajouter}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i><br>
                <span>{{Configuration}}</span>
            </div>
        </div>
        <legend><i class="fas fa-address-card"></i> {{Mes Horoscopes}}</legend>
        <?php
        if (count($eqLogics) == 0) {
            echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun équipement Horoscope trouvé, cliquer sur "Ajouter" pour commencer}}</div>';
        } else {
            // Champ de recherche
            echo '<div class="input-group" style="margin:5px;">';
            echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
            echo '<div class="input-group-btn">';
            echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
            echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
            echo '</div>';
            echo '</div>';
            // Liste des équipements du plugin
            echo '<div class="eqLogicThumbnailContainer">';
            foreach ($eqLogics as $eqLogic) {
                $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
                echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
                echo '<img src="' . $eqLogic->getImage() . '"/>';
                echo '<br>';
                echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
                echo '<span class="hiddenAsCard displayTableRight hidden">';
                echo '<span class="label label-info">' . $eqLogic->getConfiguration('autorefresh') . '</span>';
                echo '<span class="label">' . $eqLogic->getConfiguration('signe')  .  '</span>';
                echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Équipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Équipement non visible}}"></i>';
                echo '</span>';
                echo '</div>';
            }
            echo '</div>';
        }
        ?>
    </div><!-- /.eqLogicThumbnailDisplay -->
    <!-- Page de présentation de l'équipement -->
    <div class="col-xs-12 eqLogic" style="display: none;">
        <!-- barre de gestion de l'équipement -->
        <div class="input-group pull-right" style="display:inline-flex">
            <span class="input-group-btn">
                <!-- Les balises <a></a> sont volontairement fermées à la ligne suivante pour éviter les espaces entre les boutons. Ne pas modifier -->
                <a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
                </a><a class="btn btn-sm btn-default eqLogicAction" data-action="copy"><i class="fas fa-copy"></i><span class="hidden-xs"> {{Dupliquer}}</span>
                </a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
                </a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
                </a>
            </span>
        </div>
        <!-- Onglets -->
        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
            <li role="presentation"><a href="#commandtab" aria-controls="profile" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
        </ul>
        <div class="tab-content">
            <!-- Onglet de configuration de l'équipement -->
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <!-- Partie gauche de l'onglet "Equipements" -->
                <!-- Paramètres généraux de l'équipement -->
                <form class="form-horizontal">
                    <fieldset>
                        <div class="col-lg-6">
                            <legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
                            <div class="form-group ">
                                <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                                <div class="col-sm-7">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display : none;" />
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}" />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Objet parent}}</label>
                                <div class="col-sm-7">
                                    <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                                        <option value="">{{Aucun}}</option>
                                        <?php
                                        $options = '';
                                        foreach ((jeeObject::buildTree(null, false)) as $object) {
                                            $decay = $object->getConfiguration('parentNumber');
                                            $options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $decay) . $object->getName() . '</option>';
                                        }
                                        echo $options;
                                        ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Catégorie}}</label>
                                <div class="col-sm-7">
                                    <?php
                                    foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                                        echo '<label class="checkbox-inline">';
                                        echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" />' . $value['name'];
                                        echo '</label>';
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Options}}</label>
                                <div class="col-sm-7">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked />{{Activer}}</label>
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked />{{Visible}}</label>
                                </div>
                            </div>
                            <!-- Paramètres spéficique de l'équipement -->
                            <legend><i class="fas fa-cogs"></i> {{Paramètres spécifiques}}</legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Signe du zodiaque}}
                                    <sup><i class="fas fa-question-circle" title="{{Choisir un signe du zodiaque}}"></i></sup>
                                </label>
                                <div class="col-sm-7">
                                    <select id="sel_signe" class="form-control eqLogicAttr" data-l1key="configuration" data-l2key="signe">
                                        <option value=''>{{Aucun}}</option>
                                        <option value='balance'>{{Balance}}</option>
                                        <option value='belier'>{{Bélier}}</option>
                                        <option value='cancer'>{{Cancer}}</option>
                                        <option value='capricorne'>{{Capricorne}}</option>
                                        <option value='gemeaux'>{{Gémeaux}}</option>
                                        <option value='lion'>{{Lion}}</option>
                                        <option value='poissons'>{{Poissons}}</option>
                                        <option value='sagittaire'>{{Sagittaire}}</option>
                                        <option value='scorpion'>{{Scorpion}}</option>
                                        <option value='taureau'>{{Taureau}}</option>
                                        <option value='vierge'>{{Vierge}}</option>
                                        <option value='verseau'>{{Verseau}}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Source et type de l'horoscope}}
                                    <sup><i class="fas fa-question-circle" title="{{Source de l'horoscope}}"></i></sup>
                                </label>
                                <div class="col-sm-7">
                                    <select id="sel_type_horoscope" class="form-control eqLogicAttr" data-l1key="configuration" data-l2key="type_horoscope">
                                        <option value=''>{{Aucun}}</option>
                                        <optgroup label="astroway.info">
                                            <option value='APIastroway_daily'>Astroway - {{Jour}}</option>
                                            <option value='APIastroway_weekly'>Astroway - {{Hebdomadaire}}</option>
                                            <option value='APIastroway_monthly'>Astroway - {{Mensuel}}</option>
                                        </optgroup>
                                        <optgroup label="freehoroscopeapi.com">
                                            <option value='freehoroscopeapi_daily'>Freehoroscope - {{Jour}}</option>
                                            <option value='freehoroscopeapi_weekly'>Freehoroscope - {{Hebdomadaire}}</option>
                                            <option value='freehoroscopeapi_monthly'>Freehoroscope - {{Mensuel}}</option>
                                        </optgroup>
                                    </select>
                                </div>
                            </div>
                            <!-- Langue de l'horoscope : texte Astroway ou traduction Freehoroscope (affichée par desktop/js/horoscope.js quand un type est choisi) -->
                            <div class="form-group" id="horoscope_lang" style="display:none">
                                <label class="col-sm-4 control-label">{{Langue de l'horoscope}}
                                    <sup><i class="fas fa-question-circle" title="{{Langue du texte de l'horoscope : texte du site (Astroway) ou traduction du texte anglais (Freehoroscope). Nouvel équipement : langue de Jeedom, ou français si elle n'est pas dans la liste}}"></i></sup>
                                </label>
                                <div class="col-sm-7">
                                    <!-- data-default : langue de Jeedom (français si elle n'est pas dans la liste), sélectionnée si l'équipement n'a pas encore de langue -->
                                    <select id="sel_lang" class="form-control eqLogicAttr" data-l1key="configuration" data-l2key="lang" data-default="<?php echo horoscope::defaultLang(); ?>">
                                        <option value='fr'>Français</option>
                                        <option value='en'>English</option>
                                        <option value='de'>Deutsch</option>
                                        <option value='es'>Español</option>
                                        <option value='it'>Italiano</option>
                                        <option value='pt'>Português</option>
                                        <option value='nl'>Nederlands</option>
                                        <option value='pl'>Polski</option>
                                        <option value='ru'>Русский</option>
                                        <option value='uk'>Українська</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Auto-actualisation}}
                                    <sup><i class="fas fa-question-circle" title="{{Fréquence de rafraîchissement des commandes infos de l'équipement}}"></i></sup>
                                </label>
                                <div class="col-sm-7">
                                    <div class="input-group">
                                        <input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="autorefresh" placeholder="{{Cliquer sur ? pour afficher l'assistant cron}}" />
                                        <span class="input-group-btn">
                                            <a class="btn btn-default cursor jeeHelper roundedRight" data-helper="cron" title="{{Assistant cron}}">
                                                <i class="fas fa-question-circle"></i>
                                            </a>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Partie droite de l'onglet "Equipement" -->
                        <!-- Affiche l'icône du plugin par défaut mais vous pouvez y afficher les informations de votre choix -->
                        <div class="col-lg-6">
                            <legend><i class="fas fa-info"></i> {{Informations}}</legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label"></label>
                                <div class="col-sm-7 text-center">
                                    <img src="plugins/horoscope/plugin_info/horoscope_icon.png" id="img_device" class="img-responsive" style="width:120px" onerror="this.src='plugins/horoscope/plugin_info/horoscope_icon.png'" />
                                </div>
                            </div>
                            <!-- Quotas : compteur des requêtes du plugin (tous équipements) à l'ouverture de la page ; sites et usages selon le type de l'équipement (desktop/js/horoscope.js) -->
                            <div class="form-group" id="horoscope_quotas" style="display:none">
                                <label class="col-sm-4 control-label">{{Quotas}}
                                    <sup><i class="fas fa-question-circle" title="{{Requêtes envoyées par le plugin (tous équipements) dans l'heure et dans la journée en cours, et limites de sécurité au-delà desquelles le plugin n'envoie plus de requête vers le site. Valeurs à l'ouverture de la page}}"></i></sup>
                                </label>
                                <div class="col-sm-7">
                                    <?php
                                    $count = horoscope::requestCount();
                                    foreach ($count['sites'] as $site => $used) {
                                        $limits = horoscope::REQUEST_LIMITS[$site];
                                        echo '<div class="hrq-site" data-site="' . $site . '">';
                                        $name = isset(horoscope::SITES[$site]) ? '<a href="' . horoscope::SITES[$site] . '" target="_blank" rel="noopener">' . $site . '</a>' : $site;
                                        echo '<div class="hrq-head"><b>' . $name . '</b> <span class="hrq-usage"></span></div>';
                                        $rows = array('hour' => '{{Heure}}', 'day' => '{{Jour}}');
                                        if (isset($limits['chars'])) {
                                            $rows['chars'] = '{{Caractères}}';
                                        }
                                        foreach ($rows as $key => $label) {
                                            $percent = min(100, round($used[$key] * 100 / max(1, $limits[$key])));
                                            $color = ($percent >= 100) ? 'danger' : (($percent >= 75) ? 'warning' : 'success');
                                            echo '<div class="hrq-row"><span class="hrq-label">' . $label . '</span>';
                                            echo '<div class="progress hrq-bar"><div class="progress-bar progress-bar-' . $color . '" style="width:' . $percent . '%"></div></div>';
                                            echo '<span class="hrq-value">' . $used[$key] . ' / ' . $limits[$key] . '</span></div>';
                                        }
                                        echo '</div>';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div> <!-- /.tabpanel #eqlogictab-->
            <!-- Onglet des commandes de l'équipement -->
            <div role="tabpanel" class="tab-pane" id="commandtab">
                <!--  <a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a> -->
                <br><br>
                <div class="table-responsive">
                    <table id="table_cmd" class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
                                <th style="min-width:200px;width:350px;">{{Nom}}</th>
                                <th>{{Type}}</th>
                                <th style="min-width:260px;">{{Options}}</th>
                                <th>{{Valeur}}</th>
                                <th style="min-width:80px;width:200px;">{{Actions}}</th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
            </div><!-- /.tabpanel #commandtab-->

        </div><!-- /.tab-content -->
    </div><!-- /.eqLogic -->
</div><!-- /.row row-overflow -->
<style>
    /* Quotas sous l'image de l'équipement */
    #horoscope_quotas .hrq-site { margin-bottom: 8px; }
    #horoscope_quotas .hrq-head a { color: inherit; text-decoration: underline; }
    #horoscope_quotas .hrq-usage { font-size: 11px; opacity: .65; }
    #horoscope_quotas .hrq-row { display: flex; align-items: center; gap: 8px; font-size: 11px; }
    #horoscope_quotas .hrq-label { flex: 0 0 70px; opacity: .8; }
    #horoscope_quotas .hrq-bar { flex: 1; height: 8px; margin: 0; }
    #horoscope_quotas .hrq-value { flex: 0 0 85px; text-align: right; white-space: nowrap; }
</style>
<?php
include_file('desktop', 'horoscope', 'js', 'horoscope');
include_file('core', 'plugin.template', 'js');
?>