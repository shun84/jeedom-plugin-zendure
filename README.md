# Zendure

<img src="plugin_info/zendure_icon.png" alt="Icône du plugin Zendure" width="96">

Plugin [Jeedom](https://www.jeedom.com) pour les batteries solaires Zendure SolarFlow compatibles [zenSDK](https://github.com/Zendure/zenSDK). Il communique directement avec les appareils sur le réseau local : ni compte, ni cloud.

**Version 0.4.1** · Jeedom 4.4 ou supérieur · Debian 12 · sans dépendance ni démon

> Projet communautaire, sans lien avec Zendure ou Jeedom. Piloter une batterie se fait sous votre responsabilité.

## Aperçu

Capture réalisée avec le widget du plugin et des données de démonstration.

![Widgets en charge solaire, en décharge et hors ligne](docs/images/widgets.png)

## Appareils

| Appareil | État |
|---|---|
| SolarFlow 800, SolarFlow 800 Pro | Testés |
| SolarFlow 800 Plus, 1600 AC+, 2400 AC, 2400 AC+, 2400 Pro | Dans la liste zenSDK, non testés |
| Hyper 2000 | Lecture seule, via MQTT Manager (connexion au broker testée, lecture à confirmer) |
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

## Installation

1. Installer le plugin depuis GitHub (dépôt `shun84/jeedom-plugin-zendure`, branche `main`, ID logique `zendure`), puis l'activer.
2. Réserver l'adresse IP de chaque appareil dans la box.
3. Cliquer sur **Rechercher**, puis sur **Ajouter**. Si rien n'est trouvé, utiliser **Ajouter** et saisir l'adresse IP.
4. Choisir un objet parent et sauvegarder. Les commandes sont créées à la première lecture.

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
