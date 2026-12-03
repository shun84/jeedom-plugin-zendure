# Zendure

<img src="plugin_info/zendure_icon.png" alt="Icône du plugin Zendure" width="96">

Plugin [Jeedom](https://www.jeedom.com) pour les batteries solaires Zendure SolarFlow compatibles [zenSDK](https://github.com/Zendure/zenSDK). Il communique directement avec les appareils sur le réseau local : ni compte, ni cloud.

**Version 0.4.4** · Jeedom 4.4 ou supérieur · Debian 12 · sans dépendance ni démon

> Projet communautaire, sans lien avec Zendure ou Jeedom. Piloter une batterie se fait sous votre responsabilité.

## Aperçu

Capture réalisée avec le widget du plugin et des données de démonstration.

![Widgets en charge solaire, en décharge et hors ligne](docs/images/widgets.png)

## Appareils

| Appareil | État |
|---|---|
| SolarFlow 800, SolarFlow 800 Pro | Testés |
| SolarFlow 800 Plus, 1600 AC+, 2400 AC, 2400 AC+, 2400 Pro | Dans la liste zenSDK, non testés |
| Hyper 2000 | Lecture seule, via MQTT Manager (testé) : voir [Hyper 2000 et MQTT](#hyper-2000-et-mqtt) |
| Hub 1200, Hub 2000, Ace 1500, AIO 2400 | Lecture seule via MQTT Manager, non testés |

## Fonctions

- **Lecture** chaque minute : niveau, puissances solaire, batterie, maison et secteur, seuils, limites, températures, signal Wi-Fi, état de chaque batterie.
- **Batteries** reconnues par modèle, renommables, avec présence et écart de tension des cellules.
- **Énergies** (kWh), énergie disponible, temps restant et rendement estimés.
- **Calibration** : en cours, dernière charge complète (modifiable à la main) et prochaine date estimée.
- **Widget** pour PC et mobile, mis à jour en direct.
- **Pilotage manuel**, désactivé par défaut : charger, décharger, arrêter, limites, seuils, mode AC.
- **Recherche** des appareils sur le réseau.

La régulation zéro injection existe en **simulation** seulement : le plugin calcule la consigne de chaque appareil d'après le compteur, sans rien envoyer.

Chaque appareil a les commandes **Mettre en pause la régulation** et **Reprendre la régulation** (information **Régulation en pause**), à appeler depuis un scénario : heures creuses, calibration, charge manuelle... En pause, l'appareil ne reçoit aucune consigne, mais sa puissance reste comptée dans la consommation de la maison. Ces commandes n'envoient rien à l'appareil.

## Installation

1. Installer le plugin depuis GitHub (dépôt `shun84/jeedom-plugin-zendure`, branche `main`, ID logique `zendure`), puis l'activer.
2. Réserver l'adresse IP de chaque appareil dans la box.
3. Cliquer sur **Rechercher**, puis sur **Ajouter**. Si rien n'est trouvé, utiliser **Ajouter** et saisir l'adresse IP.
4. Choisir un objet parent et sauvegarder. Les commandes sont créées à la première lecture.

## Hyper 2000 et MQTT

L'Hyper 2000 n'a pas d'API locale : il publie ses valeurs sur un broker MQTT. Avec le broker de **MQTT Manager**, trois réglages sont nécessaires, testés avec un firmware v2.1.47.

1. **Rediriger l'Hyper vers le broker** de Jeedom, par Bluetooth. L'intégration Zendure de Home Assistant le fait (mode de connexion « Local », serveur = adresse de Jeedom, puis **Reset connexion**). L'Hyper redémarre.
2. **Ouvrir le port 8883 à l'Hyper** : il s'y connecte en TLS 1.2 avec d'anciens chiffrements et sans certificat client.
3. **Lui créer un utilisateur** : il se connecte avec un identifiant dérivé de son `deviceId`.

Ensuite, dans le plugin, **Rechercher** active l'écoute de ses topics, puis **Rechercher** à nouveau une minute plus tard propose l'Hyper.

> Ces réglages affaiblissent le TLS du seul port 8883 (anciens chiffrements, plus de certificat client) ; le mot de passe reste obligatoire. À réserver à un réseau local de confiance. Une mise à jour du firmware de l'Hyper peut changer ces exigences.

### Port 8883

MQTT Manager ne réécrit pas toujours son fichier à l'enregistrement de sa configuration : modifier les deux. Dans **Plugins → MQTT Manager → Configuration**, bloc `listener 8883` des paramètres Mosquitto, remplacer `require_certificate true` par :

```
require_certificate false
ciphers DEFAULT:AES256-SHA256:AES128-SHA256:AES256-SHA:AES128-SHA@SECLEVEL=0
```

Puis le fichier lu par Mosquitto, en SSH (vérifier d'abord le numéro de ligne avec `grep`) :

```sh
cd /var/www/html/plugins/mqtt2/data
grep -n "listener\|require_certificate\|ciphers" mosquitto.conf
sudo cp -p mosquitto.conf mosquitto.conf.bak
sudo sed -i 's/^require_certificate true$/require_certificate false\nciphers DEFAULT:AES256-SHA256:AES128-SHA256:AES256-SHA:AES128-SHA@SECLEVEL=0/' mosquitto.conf
sudo chown www-data:www-data mosquitto.conf
sudo systemctl restart mosquitto
```

Le `sed` ne vise que la ligne `require_certificate true`, présente seulement dans le bloc 8883 de la configuration par défaut : le vérifier avec le `grep`. Le redémarrage coupe MQTT quelques secondes pour tous les clients.

### Utilisateur de l'Hyper

Utilisateur : le `deviceId` de l'Hyper (dans les diagnostics de l'appareil Home Assistant ou dans les topics `/<productKey>/<deviceId>/...`). Mot de passe : MD5 du `deviceId`, en hexadécimal majuscule, caractères 9 à 24 (d'après l'intégration Zendure-HA).

```sh
printf '%s' 'DEVICE_ID' | md5sum | cut -c9-24 | tr 'a-f' 'A-F'
```

Ajouter la ligne `DEVICE_ID:MOT_DE_PASSE` dans **MQTT Manager → Configuration → Authentification**, sauvegarder, puis **(Re)Démarrer** le démon de MQTT Manager, qui recrée le fichier des mots de passe. Vérifier et faire relire le fichier :

```sh
sudo grep -c "^DEVICE_ID:" /var/www/html/plugins/mqtt2/data/passwords
sudo systemctl reload mosquitto
```

Si la ligne manque toujours (`0`), l'ajouter à la main :

```sh
cd /var/www/html/plugins/mqtt2/data
sudo mosquitto_passwd -b passwords 'DEVICE_ID' 'MOT_DE_PASSE'
sudo chown www-data:www-data passwords
sudo systemctl reload mosquitto
```

Ne pas publier le `deviceId` : le mot de passe s'en déduit.

### Vérifier

```sh
ss -tn state established | grep ADRESSE_IP_HYPER
sudo journalctl -u mosquitto --since "-10 min" | grep -E "ADRESSE_IP_HYPER|not authori" | tail
```

Une connexion établie vers `:8883` : c'est bon. Des « not authorised » en boucle : utilisateur ou mot de passe. « no shared cipher » ou erreur TLS : port 8883.

### Après une restauration de sauvegarde

Une sauvegarde Jeedom restaure les fichiers de MQTT Manager **tels qu'ils étaient à la date de la sauvegarde**. Si elle est antérieure à ces réglages, l'Hyper ne se connecte plus : refaire **Port 8883** et **Utilisateur de l'Hyper**, puis vérifier que ce plugin est bien dans sa dernière version (une ancienne version sans lecture MQTT fait retirer l'écoute de ses topics par MQTT Manager) et relancer **Rechercher**. Faire une nouvelle sauvegarde une fois tout rétabli.

## Pilotage

À activer par équipement avec **Autoriser le pilotage**. **Mettre d'abord en pause tout autre système** qui pilote la batterie (application, Home Assistant...) et n'autoriser le pilotage que sur un seul Jeedom.

- Le numéro de série est vérifié avant chaque ordre, et les puissances sont bornées par ce que l'appareil annonce.
- Chaque ordre est relu. S'il n'est pas confirmé, il est signalé en erreur ; il n'est jamais renvoyé automatiquement.
- Dans le widget, **Charger** et **Décharger** demandent une confirmation. **Arrêter**, ou 0 W, est immédiat.
- Changer l'adresse IP coupe le pilotage.
- Les limites et le mode sont envoyés avec `smartMode` à 1, pour ne pas écrire en mémoire flash : l'appareil reprend ses anciens réglages après un redémarrage. **Arrêter** met `smartMode` à 0, sauf si la prise secours consomme.

## Limites

- Les kWh sont calculés à partir de lectures à la minute : c'est une tendance, pas un comptage certifié. Une coupure de plus de 5 minutes n'est pas comptée.
- La prochaine calibration est une estimation (30 jours après un niveau à 100 %) : l'appareil n'annonce pas la sienne.
- Le temps restant ignore les pertes.
- Le modèle et la capacité des batteries sont déduits de leur numéro de série.

## Sécurité

- L'API locale des appareils n'est ni chiffrée ni authentifiée : à n'utiliser que sur un réseau de confiance.
- Le numéro de série complet n'est pas envoyé dans la page du widget.

## Dépannage

| Problème | Piste |
|---|---|
| « Appareil injoignable » | Vérifier l'adresse et le Wi-Fi. L'API locale peut être désactivée : dans l'application Zendure, ajouter puis quitter le HEMS, après avoir noté ses réglages |
| Rien trouvé par **Rechercher** | Docker, VLAN ou Wi-Fi filtrant le multicast : saisir l'adresse IP |
| « Un autre appareil répond à cette adresse » | L'adresse a changé de propriétaire. Après un remplacement volontaire, vider l'adresse, sauvegarder, puis la ressaisir |
| La décharge ne sort rien | Batterie au seuil bas |
| Erreur « Duplicate entry » à la sauvegarde | Un équipement du même nom existe déjà dans cet objet |

## Sources

Modèles et capacités des batteries, ordres et estimation de calibration : d'après [zenSDK](https://github.com/Zendure/zenSDK) et [Zendure-HA](https://github.com/Zendure/Zendure-HA).

## Licence

[GNU AGPL v3](LICENSE).

Quelques fichiers issus du [template de plugin Jeedom](https://github.com/jeedom/plugin-template) gardent leur notice d'origine (GNU GPL v3 ou ultérieure), compatible avec l'AGPL v3.
