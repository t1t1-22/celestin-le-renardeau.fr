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

Le bouton **Vérifier l’orthographe avec Codex** de l’onglet **Texte original** affiche les suggestions pour le passage sélectionné ou le texte entier (jusqu’à 15 000 caractères). Le texte est envoyé à OpenAI après confirmation.

Pour activer la relecture, renseigner `CELESTIN_OPENAI_API_KEY` dans le fichier `.env` privé du déploiement, avec une clé autorisée à utiliser le modèle `gpt-5.3-codex`. Recréer ensuite le conteneur WordPress avec `docker compose -p celestin up -d --no-deps wordpress`.
