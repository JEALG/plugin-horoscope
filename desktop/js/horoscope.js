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

// Sans jQuery (core 4.5+) : la réorganisation des commandes (glisser-déposer du tableau) est faite par le core (plugin.template.js)

/*
* Image du signe choisi (carte de l'équipement), à droite de la configuration de l'équipement
*/
function horoscopeShowImage(_signe) {
	var img = document.getElementById('img_device')
	if (img) img.src = _signe ? 'plugins/horoscope/core/config/img/' + _signe + '.png' : 'plugins/horoscope/plugin_info/horoscope_icon.png'
}

var horoscopeSigne = document.querySelector('.eqLogicAttr[data-l1key=configuration][data-l2key=signe]')
if (horoscopeSigne) {
	horoscopeSigne.addEventListener('change', function () {
		horoscopeShowImage(this.value)
	})
}

/*
* Choix de la langue : affiché dès qu'un type est choisi (texte Astroway ou traduction Freehoroscope)
*/
function horoscopeShowLang(_type) {
	var group = document.getElementById('horoscope_lang')
	if (group) group.style.display = (String(_type || '') !== '') ? '' : 'none'
}

/*
* Quotas sous l'image : sites utilisés par le type de l'équipement, site de l'horoscope en premier, avec leur usage
*/
function horoscopeShowQuotas(_type) {
	var block = document.getElementById('horoscope_quotas')
	if (!block) return
	var type = String(_type || '')
	var usages = null
	if (type.indexOf('APIastroway') === 0) {
		usages = [['Astroway', '{{Horoscope, Lune, planète du jour}}']]
	} else if (type.indexOf('freehoroscopeapi') === 0) {
		usages = [['Freehoroscopeapi', '{{Horoscope, chance du jour}}'], ['MyMemory', '{{Traduction}}']]
	}
	block.style.display = usages ? '' : 'none'
	if (!usages) return
	var list = block.querySelector('.col-sm-7')
	// Uniquement les sites du type sélectionné
	list.querySelectorAll('.hrq-site').forEach(function (site) {
		site.style.display = 'none'
	})
	usages.forEach(function (usage) {
		var site = list.querySelector('.hrq-site[data-site="' + usage[0] + '"]')
		if (!site) return
		site.querySelector('.hrq-usage').textContent = usage[1]
		site.style.display = ''
		list.appendChild(site)
	})
}

var horoscopeType = document.getElementById('sel_type_horoscope')
if (horoscopeType) {
	horoscopeType.addEventListener('change', function () {
		horoscopeShowLang(this.value)
		horoscopeShowQuotas(this.value)
	})
}

// Chargement de l'équipement (appelé par le core une fois les champs remplis)
function printEqLogic(_eqLogic) {
	var configuration = (_eqLogic && _eqLogic.configuration) ? _eqLogic.configuration : {}
	horoscopeShowImage(configuration.signe || '')
	horoscopeShowLang(configuration.type_horoscope || '')
	horoscopeShowQuotas(configuration.type_horoscope || '')
	// Équipement sans langue : langue de Jeedom présélectionnée (enregistrée à la sauvegarde)
	var lang = document.getElementById('sel_lang')
	if (lang && !configuration.lang) lang.value = lang.getAttribute('data-default') || 'fr'
}

/*
* Ligne d'une commande dans l'onglet Commandes (commandes info uniquement, Rafraichir non affichée)
*/
function addCmdToTable(_cmd) {
	if (!isset(_cmd)) {
		var _cmd = { configuration: {} }
	}
	if (!isset(_cmd.configuration)) {
		_cmd.configuration = {}
	}
	if (init(_cmd.logicalId) == 'refresh') {
		return
	}
	var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
	tr += '<td class="hidden-xs"><span class="cmdAttr" data-l1key="id"></span></td>'
	tr += '<td>'
	tr += '<div class="input-group">'
	tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
	tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
	tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
	tr += '</div>'
	tr += '</td>'
	tr += '<td>'
	tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
	tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
	tr += '</td>'
	tr += '<td>'
	tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
	tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
	tr += '</td>'
	tr += '<td><span class="cmdAttr" data-l1key="htmlstate"></span></td>'
	tr += '<td>'
	if (is_numeric(_cmd.id)) {
		tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure" title="{{Configuration avancée}}"><i class="fas fa-cogs"></i></a> '
		tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
	}
	tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i>'
	tr += '</td>'
	tr += '</tr>'

	var tbody = document.querySelector('#table_cmd tbody')
	tbody.insertAdjacentHTML('beforeend', tr)
	var row = tbody.lastElementChild
	row.setJeeValues(_cmd, '.cmdAttr')
	jeedom.cmd.changeType(row, init(_cmd.subType))
}
