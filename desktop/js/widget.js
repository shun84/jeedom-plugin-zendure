/* Widget Zendure SolarFlow : niveau, flux de puissance, batteries */
if (typeof window.zendureWidget !== 'object') {
  window.zendureWidget = (function () {
    var GREEN = '#27AE60'
    var ORANGE = '#E8822A'
    var RED = '#E74C3C'
    var BLUE = '#3498DB'
    var YELLOW = '#E0A800'
    var GREY = '#7F8C8D'
    var STYLE = [
      '.zw{width:100%;padding:4px 8px 8px;box-sizing:border-box;text-align:left}',
      '.zw-top{display:flex;align-items:center;gap:12px}',
      '.zw-ring{flex:none;position:relative;width:84px;height:84px}',
      '.zw-ring svg{width:84px;height:84px;display:block}',
      '.zw-level{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;font-size:1.45em;font-weight:300;white-space:nowrap}',
      '.zw-level small{font-size:.55em;margin-left:1px}',
      '.zw-info{flex:1;min-width:0}',
      '.zw-state{font-size:.82em;opacity:.85}',
      '.zw-power{font-size:1.5em;font-weight:300;line-height:1.2;white-space:nowrap}',
      '.zw small{font-size:.6em;margin-left:2px}',
      '.zw-sub{font-size:.76em;opacity:.8}',
      '.zw-flows{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}',
      '.zw-flow{flex:1 1 60px;min-width:0;text-align:center;border-radius:8px;padding:5px 2px;background:rgba(128,128,128,.14)}',
      '.zw-four .zw-flow{flex-basis:40%}',
      '.zw-flow i{font-size:1.05em}',
      '.zw-flow b{display:block;font-weight:400;white-space:nowrap}',
      '.zw-flow span.zw-label{display:block;font-size:.7em;opacity:.8}',
      '.zw-pack{display:flex;align-items:center;gap:6px;margin-top:6px;font-size:.78em}',
      '.zw-pack-name{flex:none;width:70px;opacity:.9;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
      '.zw-bar{flex:1;min-width:24px;height:7px;border-radius:4px;background:rgba(128,128,128,.25);overflow:hidden}',
      '.zw-bar div{height:100%;border-radius:4px}',
      '.zw-pack-val{flex:none;min-width:76px;text-align:right;white-space:nowrap}',
      '.zw-foot{display:flex;flex-wrap:wrap;gap:2px 10px;margin-top:8px;font-size:.76em;opacity:.85}',
      '.zw-alert{display:inline-block;margin:6px 4px 0 0;font-size:.78em;padding:1px 7px;border-radius:10px;background:#E74C3C;color:#fff}',
      '.zw-alert.zw-warn{background:#B9650F}',
      '.zw-off{opacity:.5}',
      // Version mobile : le thème jQuery Mobile ne doit pas restyler les boutons
      '.zw-ctl button,.zw-ctl input{text-transform:none;text-shadow:none;box-shadow:none;margin:0;min-height:0;font-family:inherit;letter-spacing:normal;box-sizing:border-box}',
      '.zw-ctl{margin-top:8px;padding-top:8px;border-top:1px solid rgba(128,128,128,.3);font-size:.85em}',
      '.zw-ctl-row{display:flex;align-items:center;gap:6px;margin-bottom:6px}',
      '.zw-ctl-row input{flex:1;min-width:0;width:100%;height:30px;padding:2px 8px;border:1px solid rgba(128,128,128,.5);border-radius:8px;background:transparent;color:inherit;font-size:1em}',
      '.zw-ctl-btns{display:flex;flex-wrap:wrap;gap:6px}',
      '.zw-ctl button{flex:1 1 40%;border:0;border-radius:8px;padding:7px 4px;cursor:pointer;font-size:1em;color:inherit;background:rgba(128,128,128,.18)}',
      '.zw-ctl button:hover{background:rgba(128,128,128,.32)}',
      '.zw-ctl button.zw-stop{flex-basis:100%}',
      '.zw-ctl button.zw-confirm{background:#B9650F;color:#fff}',
      '.zw-ctl button[disabled]{opacity:.5;cursor:default}',
      '.zw-msg{margin-top:6px;min-height:1.2em;overflow-wrap:anywhere}',
      '.zw-msg.zw-err{color:#E74C3C}'
    ].join('')
    var widgets = {}
    var index = {}

    function css() {
      if (document.getElementById('zendureWidgetStyle')) return
      var style = document.createElement('style')
      style.id = 'zendureWidgetStyle'
      style.textContent = STYLE
      document.head.appendChild(style)
    }

    function esc(text) {
      var node = document.createElement('span')
      node.textContent = text === null || text === undefined ? '' : String(text)
      return node.innerHTML
    }

    function num(w, key) {
      var cmd = w.data.info[key]
      var n = cmd ? parseFloat(cmd.value) : NaN
      return isNaN(n) ? null : n
    }

    function text(w, key) {
      var cmd = w.data.info[key]
      return cmd && cmd.value !== null && cmd.value !== undefined ? String(cmd.value) : ''
    }

    /* Valeur historisée cliquable : graphique sur PC, menu Historique sur mobile */
    function hist(w, key, html, title) {
      var cmd = w.data.info[key]
      var tip = esc(title || '').replace(/"/g, '&quot;')
      if (!cmd || !cmd.history) return tip ? '<span title="' + tip + '">' + html + '</span>' : html
      return '<span class="history cursor' + (w.data.mobile ? ' cmd' : '') + '" data-type="info" data-cmd_id="' + cmd.id + '" title="' + (tip ? tip + ' - clic : historique' : 'Historique') + '">' + html + '</span>'
    }

    function power(value) {
      if (value === null) return '--'
      if (Math.abs(value) >= 1000) return (Math.round(value / 10) / 100).toString().replace('.', ',') + '<small>kW</small>'
      return Math.round(value) + '<small>W</small>'
    }

    function levelColor(level, min) {
      if (level === null) return GREY
      if (level <= (min === null ? 10 : min)) return RED
      return level < 50 ? ORANGE : GREEN
    }

    function ring(level, min, max, color) {
      var r = 36
      var c = 2 * Math.PI * r
      var value = level === null ? 0 : Math.max(0, Math.min(100, level))
      var tick = function (at) {
        if (at === null || at <= 0 || at >= 100) return ''
        return '<line x1="42" y1="1" x2="42" y2="11" stroke="currentColor" stroke-width="2" opacity=".7" transform="rotate(' + at * 3.6 + ' 42 42)"/>'
      }
      return '<svg viewBox="0 0 84 84" aria-hidden="true"><circle cx="42" cy="42" r="' + r + '" fill="none" stroke="rgba(128,128,128,.25)" stroke-width="7"/>'
        + (value > 0 ? '<circle cx="42" cy="42" r="' + r + '" fill="none" stroke="' + color + '" stroke-width="7" stroke-linecap="round" stroke-dasharray="' + c * value / 100 + ' ' + c + '" transform="rotate(-90 42 42)"/>' : '')
        + tick(min) + tick(max) + '</svg>'
    }

    function flow(w, key, icon, label, color) {
      if (!w.data.info[key]) return ''
      var value = num(w, key)
      var active = value !== null && value > 0
      return '<div class="zw-flow"><i class="' + icon + '" style="color:' + (active ? color : GREY) + '"></i><b>' + hist(w, key, power(value)) + '</b><span class="zw-label">' + label + '</span></div>'
    }

    function duration(minutes) {
      if (minutes >= 1440) return Math.floor(minutes / 1440) + ' j ' + Math.floor(minutes % 1440 / 60) + ' h'
      return Math.floor(minutes / 60) + ' h ' + ('0' + Math.round(minutes % 60)).slice(-2)
    }

    /* Estimation seulement : l'appareil n'annonce pas sa prochaine calibration */
    function calibration(w) {
      if (!w.data.info.nextCalibration) return ''
      var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text(w, 'nextCalibration'))
      var days = num(w, 'calibrationDays')
      var label = 'Calibration : en attente d\'un 100 %'
      var soon = false
      if (match && days !== null) {
        soon = days <= 3
        label = 'Calibration estimée ' + (days < 0 ? 'dépassée (' : 'le ') + match[3] + '/' + match[2] + (days < 0 ? ')' : ' (' + days + ' j)')
      }
      var last = text(w, 'lastFull')
      return '<div class="zw-foot" title="' + (last ? 'Dernière charge complète : ' + esc(last).replace(/"/g, '&quot;') : 'Estimée 30 jours après une charge à 100 %') + '"><span' + (soon ? ' style="color:' + ORANGE + '"' : '') + '><i class="fas fa-calendar-alt"></i> ' + label + '</span></div>'
    }

    function packHtml(w, pack, min) {
      var level = num(w, pack.key + '.socLevel')
      var watts = num(w, pack.key + '.power')
      var absent = num(w, pack.key + '.present') === 0
      var state = text(w, pack.key + '.state')
      var temp = num(w, pack.key + '.maxTemp')
      var sign = state == 'Décharge' && watts ? '-' : ''
      var value = absent ? 'absente' : (level === null ? '--' : Math.round(level) + ' %') + (watts === null ? '' : ' · ' + sign + Math.round(Math.abs(watts)) + ' W')
      var title = pack.label + (state ? ' - ' + state : '') + (temp === null ? '' : ' - ' + temp.toString().replace('.', ',') + ' °C')
      var tip = ' title="' + esc(title).replace(/"/g, '&quot;') + '"'
      return '<div class="zw-pack' + (absent ? ' zw-off' : '') + '"><span class="zw-pack-name"' + tip + '>' + esc(pack.label) + '</span>'
        + '<div class="zw-bar"' + tip + '><div style="width:' + (absent || level === null ? 0 : Math.max(0, Math.min(100, level))) + '%;background:' + levelColor(level, min) + '"></div></div>'
        + '<span class="zw-pack-val">' + hist(w, pack.key + '.socLevel', value, title) + '</span></div>'
    }

    function energyHtml(w) {
      var html = ''
      var available = num(w, 'availableEnergy')
      var capacity = num(w, 'capacity')
      if (available !== null && capacity !== null) {
        html += '<div class="zw-sub">' + hist(w, 'availableEnergy', kwh(available) + ' / ' + kwh(capacity) + ' kWh', 'Disponible au-dessus du seuil bas / capacité totale') + '</div>'
      }
      var remaining = text(w, 'remainingText')
      if (remaining != '' && remaining != 'Au repos') html += '<div class="zw-sub">' + esc(remaining) + '</div>'
      if (text(w, 'socLimit').indexOf('bloquée') > 0) html += '<div class="zw-sub" style="color:' + ORANGE + '">' + esc(text(w, 'socLimit')) + '</div>'
      if (num(w, 'heatState') === 1) html += '<div class="zw-sub"><i class="fas fa-fire"></i> Chauffage batterie</div>'
      return html
    }

    function kwh(value) {
      return (Math.round(value * 10) / 10).toFixed(1).replace('.', ',')
    }

    function render(w) {
      var level = num(w, 'electricLevel')
      var min = num(w, 'minSoc')
      var max = num(w, 'socSet')
      var battery = num(w, 'batteryPower')
      var state = text(w, 'packState')
      var offline = num(w, 'online') === 0
      var color = battery > 0 ? GREEN : (battery < 0 ? ORANGE : GREY)
      // Le total de l'appareil peut rester à 0 alors que les batteries se déchargent un peu
      var label = state == '' ? 'État inconnu' : (state == 'Décharge' && battery === 0 ? 'Décharge au repos' : state)
      var autonomy = num(w, 'remainOutTime')
      var html = ''
      if (offline) html += '<span class="zw-alert"><i class="fas fa-unlink"></i> Hors ligne, dernières valeurs connues</span>'
      if (num(w, 'socStatus') === 1) html += '<span class="zw-alert zw-warn"><i class="fas fa-sync"></i> Calibration en cours</span>'
      if (num(w, 'is_error') === 1) html += '<span class="zw-alert"><i class="fas fa-exclamation-triangle"></i> Défaut</span>'
      html += '<div' + (offline ? ' class="zw-off"' : '') + '><div class="zw-top"><div class="zw-ring">' + ring(level, min, max, levelColor(level, min))
        + '<div class="zw-level">' + hist(w, 'electricLevel', (level === null ? '--' : Math.round(level)) + '<small>%</small>') + '</div></div>'
        + '<div class="zw-info"><div class="zw-state">' + esc(label) + '</div>'
        + '<div class="zw-power" style="color:' + color + '">' + hist(w, 'batteryPower', (battery > 0 ? '+' : '') + power(battery)) + '</div>'
        + (min === null || max === null ? '' : '<div class="zw-sub">Seuils ' + Math.round(min) + ' - ' + Math.round(max) + ' %</div>')
        + energyHtml(w)
        // Sans capacité connue : autonomie de l'appareil, qui garde son ancienne valeur au repos
        + (!w.data.info.remainingText && battery < 0 && autonomy > 0 ? '<div class="zw-sub">Autonomie ' + duration(autonomy) + '</div>' : '')
        + '</div></div><div class="zw-flows' + (w.data.info.gridOffPower ? ' zw-four' : '') + '">'
        + flow(w, 'solarInputPower', 'fas fa-solar-panel', 'Solaire', YELLOW)
        + flow(w, 'outputHomePower', 'fas fa-home', 'Maison', GREEN)
        + flow(w, 'gridInputPower', 'fas fa-plug', 'Secteur', BLUE)
        + flow(w, 'gridOffPower', 'fas fa-life-ring', 'Secours', BLUE)
        + '</div>'
      w.data.packs.forEach(function (pack) { html += packHtml(w, pack, min) })
      var foot = []
      var limit = num(w, 'outputLimit')
      var temp = num(w, 'hyperTmp')
      var rssi = num(w, 'rssi')
      if (limit !== null) foot.push('<span title="Limite de sortie"><i class="fas fa-tachometer-alt"></i> ' + Math.round(limit) + ' W</span>')
      if (temp !== null) foot.push(hist(w, 'hyperTmp', '<i class="fas fa-thermometer-half"></i> ' + temp.toString().replace('.', ',') + ' °C'))
      if (rssi !== null) foot.push('<span title="Signal Wi-Fi"' + (rssi <= -85 ? ' style="color:' + RED + '"' : '') + '><i class="fas fa-wifi"></i> ' + Math.round(rssi) + ' dBm</span>')
      html += '<div class="zw-foot">' + foot.join('') + '</div>' + calibration(w) + '</div>'
      w.body.innerHTML = html
      updateControls(w)
    }

    /* Zone de pilotage : construite une seule fois, pour ne pas perdre la saisie à chaque mise à jour */
    function buildControls(w) {
      var actions = w.data.actions
      if (!actions || !actions.charge || !actions.discharge || !actions.stop) return
      var ctl = document.createElement('div')
      ctl.className = 'zw-ctl'
      ctl.innerHTML = '<div class="zw-ctl-row"><input data-role="none" type="text" inputmode="numeric" maxlength="5" autocomplete="off" placeholder="Puissance" aria-label="Puissance en watts"><span>W</span></div>'
        + '<div class="zw-ctl-btns"><button data-role="none" type="button" data-zw="charge"></button><button data-role="none" type="button" data-zw="discharge"></button><button data-role="none" type="button" class="zw-stop" data-zw="stop"></button></div>'
        + '<div class="zw-msg" aria-live="polite"></div>'
      w.root.appendChild(ctl)
      w.ctl = ctl
      w.input = ctl.querySelector('input')
      w.msg = ctl.querySelector('.zw-msg')
      w.input.addEventListener('input', function () {
        // La valeur a changé : la confirmation ne vaut plus
        cancelConfirm(w)
        message(w, '', false)
      })
      ctl.addEventListener('click', function (event) {
        event.stopPropagation()
        var button = event.target.closest('[data-zw]')
        if (button && !button.disabled) onAction(w, button.getAttribute('data-zw'))
      })
    }

    function message(w, value, error) {
      w.msg.textContent = value
      w.msg.className = 'zw-msg' + (error ? ' zw-err' : '')
    }

    function cancelConfirm(w) {
      clearTimeout(w.confirmTimer)
      w.confirm = null
      updateControls(w)
    }

    function updateControls(w) {
      if (!w.ctl) return
      var offline = num(w, 'online') === 0
      var labels = { charge: 'Charger', discharge: 'Décharger', stop: 'Arrêter' }
      Object.keys(labels).forEach(function (key) {
        var button = w.ctl.querySelector('[data-zw="' + key + '"]')
        var confirming = w.confirm && w.confirm.action == key
        button.textContent = w.pending == key ? 'Envoi…' : (confirming ? 'Confirmer ' + w.confirm.watts + ' W' : labels[key])
        button.classList.toggle('zw-confirm', !!confirming)
        button.disabled = !!w.pending || offline
      })
      w.input.disabled = !!w.pending || offline
    }

    function onAction(w, action) {
      if (w.pending) return
      // Arrêter est toujours immédiat
      if (action == 'stop') {
        cancelConfirm(w)
        return send(w, action, null)
      }
      var typed = w.input.value.trim()
      // 0 W : même chose qu'Arrêter
      if (/^0+$/.test(typed)) {
        cancelConfirm(w)
        return send(w, 'stop', null)
      }
      var max = w.data.actions[action].max
      if (!/^\d+$/.test(typed) || parseInt(typed, 10) < 1 || parseInt(typed, 10) > max) {
        cancelConfirm(w)
        return message(w, 'Saisir une puissance de 1 à ' + max + ' W, ou 0 pour arrêter', true)
      }
      var watts = parseInt(typed, 10)
      if (w.confirm && w.confirm.action == action && w.confirm.watts == watts) {
        cancelConfirm(w)
        return send(w, action, watts)
      }
      clearTimeout(w.confirmTimer)
      w.confirm = { action: action, watts: watts }
      w.confirmTimer = setTimeout(function () { cancelConfirm(w) }, 5000)
      var level = num(w, 'electricLevel')
      var min = num(w, 'minSoc')
      message(w, action == 'discharge' && level !== null && min !== null && level <= min ? 'Batterie au seuil bas : sans solaire, rien ne sortira' : '', false)
      updateControls(w)
    }

    function send(w, action, watts) {
      w.pending = action
      message(w, '', false)
      updateControls(w)
      var params = {
        id: w.data.actions[action].id,
        notify: false,
        error: function (error) {
          done(w)
          message(w, error && error.message ? String(error.message) : 'Ordre en échec', true)
        },
        success: function () {
          done(w)
          message(w, action == 'stop' ? 'Arrêt confirmé' : (action == 'charge' ? 'Charge' : 'Décharge') + ' à ' + watts + ' W confirmée', false)
          w.input.value = ''
          // La puissance met quelques secondes à s'établir : une relecture, sans ordre
          if (w.data.actions.refresh) {
            setTimeout(function () {
              if (document.body.contains(w.root)) jeedom.cmd.execute({ id: w.data.actions.refresh.id, notify: false, error: function () {}, success: function () {} })
            }, 15000)
          }
        }
      }
      if (watts !== null) params.value = { slider: watts }
      jeedom.cmd.execute(params)
    }

    function done(w) {
      w.pending = null
      updateControls(w)
    }

    function onUpdate(_options) {
      (index[_options.cmd_id] || []).forEach(function (ref) {
        var w = widgets[ref[0]]
        if (!w || !document.body.contains(w.root)) {
          delete widgets[ref[0]]
          return
        }
        w.data.info[ref[1]].value = _options.value
        // Une lecture met à jour plusieurs commandes : un seul affichage
        clearTimeout(w.timer)
        w.timer = setTimeout(function () { render(w) }, 50)
      })
    }

    function init(_id, _data) {
      css()
      var root = document.getElementById(_id)
      if (!root) return
      var w = { id: _id, root: root, data: _data, timer: null, body: document.createElement('div'), ctl: null, confirm: null, confirmTimer: null, pending: null }
      root.appendChild(w.body)
      buildControls(w)
      widgets[_id] = w
      Object.keys(_data.info).forEach(function (key) {
        var cmdId = _data.info[key].id
        index[cmdId] = (index[cmdId] || []).filter(function (ref) { return widgets[ref[0]] })
        index[cmdId].push([_id, key])
        if (window.jeedom && jeedom.cmd && jeedom.cmd.addUpdateFunction) jeedom.cmd.addUpdateFunction(cmdId, onUpdate)
      })
      render(w)
    }

    return { init: init }
  })()
}
