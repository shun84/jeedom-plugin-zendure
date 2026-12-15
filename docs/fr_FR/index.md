# Zendure

Lecture locale (sans cloud ni compte) des appareils Zendure compatibles zenSDK : SolarFlow 800, 800 Plus, 800 Pro, 1600 AC+, 2400 AC, 2400 AC+, 2400 Pro. Le Hyper 2000 ne l'est pas.

1. Réserver l'adresse IP de l'appareil dans la box.
2. Créer un équipement, saisir l'adresse, cliquer sur **Tester**, puis sauvegarder.
3. Les commandes sont créées à la première lecture, puis actualisées chaque minute.

**Puissance batterie** est positive en charge et négative en décharge.

Si l'appareil est injoignable, son API locale est peut-être désactivée : dans l'app Zendure, ajouter puis quitter le HEMS.

## Pilotage (désactivé par défaut)

Cocher **Autoriser le pilotage** sur l'équipement, puis sauvegarder : les actions sont créées, masquées, à la lecture suivante. Mettre d'abord en pause tout autre système qui pilote la batterie.

- Limites de sortie et de charge, mode AC, seuils haut et bas, arrêt.
- Valeurs bornées par ce que l'appareil annonce ; numéro de série vérifié avant chaque ordre.
- Chaque ordre est relu ; il échoue s'il n'est pas confirmé, et n'est jamais renvoyé automatiquement.
- Changer l'adresse IP coupe le pilotage.

## Rechercher

Le bouton **Rechercher** interroge le réseau (mDNS, une vingtaine de secondes au plus) et liste les appareils trouvés. Rien n'est ajouté sans clic sur **Ajouter**, et le pilotage reste désactivé. Si rien n'est trouvé (Docker, Wi-Fi, VLAN), ajouter l'appareil avec son adresse IP.

## Énergies et estimations

L'appareil ne fournit pas de compteurs : les kWh sont calculés à partir des puissances lues chaque minute, depuis l'installation. Une coupure de plus de 5 minutes n'est pas comptée. Le temps restant ignore les pertes ; le rendement apparaît après 5 kWh chargés et 5 kWh déchargés.

## Appareils MQTT (Hyper 2000, Ace 1500...)

Ces appareils n'ont pas d'API locale : ils publient sur un broker MQTT. Si l'appareil est connecté au broker de **MQTT Manager**, cliquer sur **Rechercher** active l'écoute de leurs topics (ceux qui commencent par « / »), puis relancer la recherche une minute plus tard. Lecture seule : aucun ordre n'est envoyé.

## Régulation (simulation)

Dans la configuration du plugin : choisir le **compteur** (puissance au compteur général, positive à l'achat) et le mode **Simulation**. À chaque nouvelle mesure (au plus toutes les 4 secondes), le plugin calcule la puissance que chaque appareil devrait fournir (+) ou absorber (-) et l'enregistre dans sa commande **Consigne simulée**. Rien n'est envoyé aux appareils : comparer cette consigne avec ce qu'ils font réellement.

Une batterie qui remonte depuis son seuil bas est ménagée : tant qu'elle n'a pas regagné 10 points au-dessus de son seuil, la puissance qu'elle peut fournir monte progressivement de son solaire du moment à sa puissance maximale (à 1 point du seuil, elle ne fournit guère plus que son solaire). Une batterie qui descend vers son seuil, le soir, se vide à pleine puissance jusqu'au seuil, comme avec Zendure Manager.

Exclure de la recharge secteur (option de chaque équipement) : l'appareil ne reçoit jamais de consigne de charge depuis le secteur ; son solaire continue de le recharger et il peut toujours décharger vers la maison. À cocher par exemple sur un SolarFlow 800, que Zendure Manager ne recharge presque jamais sur le secteur.

Renvoyer le solaire quand la batterie est pleine (option de chaque équipement) : à son niveau maximal, l'appareil reçoit une consigne égale à son solaire du moment, au lieu de 0 W (ce qui briderait son solaire) ; les autres batteries absorbent ce surplus si elles peuvent encore charger. À cocher sur les mêmes appareils que l'option « exportation d'énergie » de Zendure Manager.

Données trop anciennes : un appareil sans données récentes (plus de 2 minutes en MQTT, ou qui ne répond pas) est ignoré dans le calcul et sa consigne simulée passe à 0. Si le compteur n'envoie plus rien depuis 5 minutes, toutes les consignes simulées passent à 0 jusqu'à sa prochaine mesure. Chaque disparition et chaque retour sont notés une fois dans le log du plugin (avertissement à la disparition).
