# Site Célestin le renardeau — WordPress / Astra

Le dépôt déploie WordPress et MariaDB avec les volumes persistants existants. Le module personnalisé `site/celestin-site.php` est monté en lecture seule dans les mu-plugins WordPress. Aucun conteneur Factify n'est modifié.

## Dans l'administration
Ouvrir **Site Célestin** dans le menu de gauche pour choisir les illustrations depuis la médiathèque et modifier les textes du slide et de Fleuriville.

Les rubriques WordPress dédiées sont : **Livres, Mini-histoires, Mes petites activités, Personnages et Lieux de Fleuriville**. L'accueil présente les trois dernières publications. Les pages **Accueil, Fleuriville, Notre histoire, Rejoins l'aventure et Nous contacter** sont créées à la première visite de l'administration si elles n'existent pas déjà.

## Images
Le dépôt contient la mise en page et les emplacements d'images, pas les illustrations finales : importez des images depuis **Médias > Ajouter**, puis sélectionnez-les dans **Site Célestin**. Les dessins de maquette restent provisoires : remplacer par les créations originales avant la publication.

## Déploiement
Le workflow existant déploie le projet Docker. Les volumes WordPress et MariaDB sont conservés. **Ne pas exécuter docker compose down -v** sur le serveur.

## Relecture des histoires avec Codex

Dans l’onglet **Texte original**, le bouton **Relire et améliorer avec Choupinou** envoie le passage sélectionné ou le texte entier à OpenAI (jusqu’à 15 000 caractères). La relecture éditoriale distingue les corrections certaines des reformulations facultatives, adaptées au style d’un livre jeunesse. Les suggestions s’affichent dans la marge droite. **Voir le passage** sélectionne l’extrait, **Accepter le changement** applique le remplacement s’il peut être situé sans ambiguïté et sans altérer la mise en forme, et **Résoudre** retire le commentaire sans modifier le texte. Les passages traversant plusieurs éléments de mise en forme doivent être modifiés manuellement. Pour une proposition ciblée, sélectionne une phrase et clique sur **Reformule cette phrase** dans la barre de l’éditeur. Le pont Codex doit être à jour pour traiter cette demande.

### Utiliser Codex déjà connecté sur le serveur

Exécuter le pont depuis le compte de service non privilégié qui dispose du CLI Codex connecté. Le script utilise sa connexion existante. Il requiert Python 3 et une version récente du CLI qui prend en charge les options d’exécution isolée.

1. Relever l’adresse privée de l’hôte Docker accessible depuis WordPress. Avec le pont Docker par défaut, la commande suivante donne cette adresse.

   ```sh
   docker network inspect bridge --format '{{(index .IPAM.Config 0).Gateway}}'
   ```

2. Générer un jeton de service avec `openssl rand -hex 32`. Configurer sa valeur dans l’environnement du service qui lance le pont et dans `CELESTIN_CODEX_PROOFREAD_TOKEN` du fichier `.env` privé du déploiement. Dans ce même fichier, renseigner `CELESTIN_CODEX_PROOFREAD_URL` avec `http://ADRESSE_PRIVÉE:8765/proofread`.
3. Lancer la commande suivante avec le jeton présent dans l’environnement du compte de service. Configurer son superviseur habituel pour la relancer au redémarrage. Le port 8765 doit être accessible au conteneur WordPress sur le réseau privé.

   ```sh
   python3 scripts/codex-proofread-bridge.py --bind ADRESSE_PRIVÉE
   ```

4. Appliquer la configuration WordPress avec `docker compose -p celestin up -d --no-deps wordpress`.

### Utiliser directement l’API OpenAI

Laisser `CELESTIN_CODEX_PROOFREAD_URL` vide et renseigner `CELESTIN_OPENAI_API_KEY` dans le fichier `.env` privé du déploiement, avec une clé autorisée à utiliser le modèle `gpt-5.3-codex`. Appliquer la configuration WordPress avec `docker compose -p celestin up -d --no-deps wordpress`.

Si le pont est installé dans `/usr/local/lib/celestin/` via le service `celestin-codex`, actualiser cette copie après une modification du script, puis redémarrer le service :

```sh
install -m 755 scripts/codex-proofread-bridge.py /usr/local/lib/celestin/codex-proofread-bridge.py
systemctl restart celestin-codex
```
