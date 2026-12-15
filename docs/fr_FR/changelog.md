# Changelog Zendure

# 0.4.11

- Simulation : le plafond de décharge progressif ne s'applique plus qu'à une batterie qui remonte depuis son seuil bas. Le soir, une batterie qui descend vers son seuil se vide de nouveau à pleine puissance, comme avec Zendure Manager (le 15 décembre à 19:30, la 0.4.10 ne demandait que 1 269 W sur 2 336). Rejoué sur 9 journées : écart total 17,45 kWh (0.4.10 : 17,48 ; 0.4.9 : 17,93)

# 0.4.10

- Simulation : plafond de décharge progressif près du seuil bas. Sur les 10 points au-dessus du seuil, la puissance demandée à une batterie monte de son solaire à sa puissance maximale (à 1 point du seuil, elle pouvait recevoir sa puissance maximale). Rejoué sur 8 journées réelles : plus proche de Zendure Manager 6 jours sur 8, écart total de 16,07 à 15,46 kWh

# 0.4.9

- Simulation : option d'équipement « Renvoyer le solaire quand la batterie est pleine », comme l'exportation d'énergie de Zendure Manager. À son niveau maximal, l'appareil reçoit une consigne égale à son solaire (elle était de 0 W, ce qui aurait bridé son solaire en régulation réelle) et les autres batteries absorbent ce surplus

# 0.4.8

- Simulation : option d'équipement « Exclure de la recharge secteur ». L'appareil ne reçoit plus de consigne de charge depuis le secteur (son solaire et la décharge ne changent pas). Zendure Manager ne recharge presque jamais un SolarFlow 800 sur le secteur : en l'excluant, l'écart de la simulation en charge passe de 1,03 à 0,22 kWh sur une journée réelle

# 0.4.7

- Simulation, protection contre les données trop anciennes : un appareil sans données récentes reçoit une consigne simulée de 0 W (il gardait sa dernière consigne) ; si le compteur n'envoie plus rien depuis 5 minutes, toutes les consignes simulées passent à 0 (elles restaient figées). Disparitions et retours sont notés dans le log

# 0.4.6

- Simulation : une batterie sous son seuil bas (vidée par la prise secours...) garde son solaire pour remonter au seuil, comme l'appareil : elle ne reçoit plus de consigne de décharge (rejoué sur une matinée réelle : écart de 1,34 à 1,16 kWh)

# 0.4.5

- Simulation, répartition plus proche de Zendure Manager (rejouée sur une journée réelle : écart de 1,50 à 1,23 kWh) : en décharge, la batterie la plus pleine au-dessus de son seuil bas travaille d'abord ; en charge secteur, seule la puissance de charge que le solaire de la batterie n'occupe pas déjà est utilisée

# 0.4.4

- Commandes « Mettre en pause la régulation » et « Reprendre la régulation », pour un scénario (heures creuses...) : en pause, l'appareil reçoit une consigne simulée de 0 W. Rien n'est envoyé à l'appareil

# 0.4.3

- Historique précis (lissage « Aucun », purge à 6 mois) sur la consigne simulée, les puissances maison, secteur et solaire et le niveau : la moyenne horaire de Jeedom effaçait les retours à 0. Appliqué une fois à la mise à jour ; un lissage déjà choisi est conservé

# 0.4.2

- Simulation : une batterie au seuil bas ne reçoit plus qu'au plus son solaire du moment (elle recevait jusqu'à sa puissance maximale dès qu'un peu de soleil arrivait)

# 0.4.1

- Simulation : l'écoute du compteur était supprimée par Jeedom à la première mesure

# 0.4.0

- Régulation zéro injection en simulation : consigne calculée par appareil, aucun ordre envoyé

# 0.3.1

- Date de dernière charge complète modifiable à la main (calibration)

# 0.3.0

- Lecture des appareils sans API locale (Hyper 2000, Ace 1500...) via MQTT Manager, en lecture seule

# 0.2.1

- Widget : une seule infobulle par valeur

# 0.2.0

- Compteurs d'énergie (kWh) calculés, énergie disponible, temps restant et rendement estimés
- Limite batterie, bypass, chauffage, réseau, niveau de défaut, écart de cellules

# 0.1.1

- Recherche : appareils annoncés en _http._tcp

# 0.1

- Lecture locale des SolarFlow compatibles zenSDK (lecture seule)
- Pilotage manuel, désactivé par défaut
- Widget, noms des batteries, suivi de la calibration (date estimée)
- Recherche des appareils sur le réseau
