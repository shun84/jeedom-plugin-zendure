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

/* Fonction permettant l'affichage des commandes dans l'équipement */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  let tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">'
  tr += '<option value="">{{Aucune}}</option>'
  tr += '</select>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '<div style="margin-top:7px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="Unité" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i></td>'
  tr += '</tr>'
  document.querySelector('#table_cmd tbody').insertAdjacentHTML('beforeend', tr)
  tr = document.querySelectorAll('#table_cmd tbody tr').last()
  jeedom.eqLogic.buildSelectCmd({
    id: document.querySelector('.eqLogicAttr[data-l1key=id]').jeeValue(),
    filter: { type: 'info' },
    error: function (error) {
      jeedomUtils.showAlert({
        message: error.message,
        level: 'danger'
      })
    },
    success: function (result) {
      tr.querySelector('.cmdAttr[data-l1key=value]').insertAdjacentHTML('beforeend', result)
      tr.setJeeValues(_cmd, '.cmdAttr')
      jeedom.cmd.changeType(tr, init(_cmd.subType))
    }
  })
}

/* Teste l'adresse saisie, sans rien enregistrer */
document.getElementById('bt_zendureTest')?.addEventListener('click', function () {
  domUtils.ajax({
    type: 'POST',
    url: 'plugins/zendure/core/ajax/zendure.ajax.php',
    data: {
      action: 'test',
      host: document.querySelector('.eqLogicAttr[data-l2key=host]').jeeValue()
    },
    dataType: 'json',
    error: function (error) {
      jeedomUtils.showAlert({ message: error.message, level: 'danger' })
    },
    success: function (data) {
      if (data.state != 'ok') {
        jeedomUtils.showAlert({ message: data.result, level: 'danger' })
        return
      }
      const escape = document.createElement('span')
      escape.textContent = data.result.product
      jeedomUtils.showAlert({
        message: '{{Appareil trouvé}} : ' + escape.innerHTML + ' - ' + data.result.level + ' % - ' + data.result.packs + ' {{batterie(s)}}',
        level: 'success'
      })
    }
  })
})

/* Supprime les commandes des batteries absentes, après confirmation */
document.getElementById('bt_zendureCleanPacks')?.addEventListener('click', function () {
  const id = document.querySelector('.eqLogicAttr[data-l1key=id]').jeeValue()
  const call = function (data, success) {
    domUtils.ajax({
      type: 'POST',
      url: 'plugins/zendure/core/ajax/zendure.ajax.php',
      data: data,
      dataType: 'json',
      error: function (error) {
        jeedomUtils.showAlert({ message: error.message, level: 'danger' })
      },
      success: function (data) {
        if (data.state != 'ok') {
          jeedomUtils.showAlert({ message: data.result, level: 'danger' })
          return
        }
        success(data.result)
      }
    })
  }
  call({ action: 'absentPacks', id: id }, function (packs) {
    if (packs.length == 0) {
      jeedomUtils.showAlert({ message: '{{Aucune batterie absente}}', level: 'success' })
      return
    }
    const list = packs.map(p => p.sn + ' (' + p.count + ' {{commandes}})').join(', ')
    jeeDialog.confirm('{{Supprimer définitivement ces batteries et leur historique ?}} ' + list, function (result) {
      if (!result) {
        return
      }
      call({ action: 'cleanPacks', id: id, sns: JSON.stringify(packs.map(p => p.sn)) }, function () {
        jeedomUtils.loadPage(document.URL)
      })
    })
  })
})

/* Un champ de nom par batterie connue */
function printEqLogic(_eqLogic) {
  const root = document.getElementById('div_zendurePacks')
  if (!root) return
  root.textContent = ''
  const sns = []
  const cmds = _eqLogic.cmd || []
  for (const i in cmds) {
    const match = /^pack::([A-Za-z0-9_-]{4,40})::/.exec(cmds[i].logicalId || '')
    if (match && !sns.includes(match[1])) sns.push(match[1])
  }
  if (sns.length == 0) {
    root.textContent = '{{Les batteries apparaîtront après la première lecture.}}'
    return
  }
  sns.forEach(function (sn) {
    const group = document.createElement('div')
    group.className = 'form-group'
    const label = document.createElement('label')
    label.className = 'col-sm-4 control-label'
    label.textContent = sn
    const col = document.createElement('div')
    col.className = 'col-sm-6'
    const input = document.createElement('input')
    input.type = 'text'
    input.maxLength = 30
    input.placeholder = '{{Automatique : modèle de la batterie}}'
    input.className = 'eqLogicAttr form-control'
    input.setAttribute('data-l1key', 'configuration')
    input.setAttribute('data-l2key', 'packName::' + sn)
    input.value = (_eqLogic.configuration || {})['packName::' + sn] || ''
    col.appendChild(input)
    group.appendChild(label)
    group.appendChild(col)
    root.appendChild(group)
  })
}

/* Recherche des appareils sur le réseau ; rien n'est ajouté sans clic */
document.getElementById('bt_zendureSearch')?.addEventListener('click', function () {
  const root = document.getElementById('div_zendureSearch')
  if (root.dataset.busy == '1') return
  const call = function (data, success, failure) {
    domUtils.ajax({
      type: 'POST',
      url: 'plugins/zendure/core/ajax/zendure.ajax.php',
      data: data,
      dataType: 'json',
      error: function (error) {
        failure(error.message)
      },
      success: function (data) {
        if (data.state != 'ok') {
          failure(data.result)
          return
        }
        success(data.result)
      }
    })
  }
  const say = function (text, level) {
    const box = document.createElement('div')
    box.className = 'alert alert-' + level
    box.textContent = text
    root.textContent = ''
    root.appendChild(box)
  }
  root.dataset.busy = '1'
  say('{{Recherche en cours, une dizaine de secondes...}}', 'info')
  call({ action: 'search' }, function (result) {
    root.dataset.busy = '0'
    const devices = result.devices
    const notes = { new: '{{Écoute MQTT activée (Hyper, Ace...) : relancez la recherche dans une minute.}}', busy: '{{Les topics MQTT de ces appareils sont déjà pris par un autre plugin.}}' }
    if (devices.length == 0) {
      say((notes[result.mqtt] ? notes[result.mqtt] + ' ' : '') + '{{Aucun appareil trouvé. La recherche ne traverse pas toujours Docker ou le Wi-Fi : ajoutez-le avec son adresse IP.}}', 'warning')
      return
    }
    const table = document.createElement('table')
    table.className = 'table table-condensed'
    devices.forEach(function (device) {
      const row = table.insertRow()
      row.insertCell().textContent = device.name
      row.insertCell().textContent = device.ip
      const cell = row.insertCell()
      if (device.existing != '') {
        cell.textContent = '{{Déjà ajouté}} : ' + device.existing + (device.moved ? ' ({{adresse différente, à modifier dans l\'équipement}})' : '')
        return
      }
      const button = document.createElement('a')
      button.className = 'btn btn-success btn-xs'
      button.textContent = '{{Ajouter}}'
      button.addEventListener('click', function () {
        if (button.classList.contains('disabled')) return
        button.classList.add('disabled')
        call(device.token ? { action: 'addMqttDevice', token: device.token } : { action: 'addDevice', ip: device.ip }, function () {
          cell.textContent = '{{Ajouté : rechargez la page}}'
        }, function (message) {
          button.classList.remove('disabled')
          jeedomUtils.showAlert({ message: message, level: 'danger' })
        })
      })
      cell.appendChild(button)
    })
    root.textContent = ''
    if (notes[result.mqtt]) say(notes[result.mqtt], 'info')
    root.appendChild(table)
  }, function (message) {
    root.dataset.busy = '0'
    say(String(message), 'danger')
  })
})
