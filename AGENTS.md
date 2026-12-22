# Consignes de développement Célestin

## Versions officielles de l'espace relecteur

L'équipe de développement (y compris les assistants) décide si une évolution de l'espace relecteur justifie une version officielle. Ne pas demander à l'administratrice de détecter ou de publier elle-même une version majeure. Ne pas confondre un commit, un déploiement et une version officielle.

- Correctif, réglage CSS, ajustement de bouton, correction de traduction : aucun changement de version officielle, aucune notification.
- Amélioration fonctionnelle cohérente, livrée et prête à être utilisée : version mineure si appropriée (1.0 vers 1.1), aucune notification.
- Nouvelle capacité structurante ou refonte significative d'un parcours complet, cohérente et prête à être utilisée : version majeure (1.x vers 2.0). Préparer les nouveautés en français, du point de vue du relecteur, en incluant les améliorations pertinentes depuis la dernière version majeure. Ne pas annoncer une fonctionnalité partielle ou en cours de construction.
- Plateforme générale / atelier / WordPress : jamais de notification de version aux relecteurs.

Pour publier une version officielle de l'espace relecteur, modifier `celestin-core/reviewer-release.json` dans le même commit que les derniers changements de la version. Exemple de contenu :

```json
{"release":{"id":"relecture-parcours-complet-2027-01","level":"major","notes":"Nouveautés en français, concrètes et compréhensibles."}}
```

Utiliser un identifiant unique et stable pour cette version, un niveau `minor` ou `major`, et des notes de 1 500 octets maximum. Le déploiement de production calcule le numéro suivant à partir de la version officielle réellement enregistrée. Il publie la version après ses contrôles de santé et envoie les notifications seulement si le niveau est majeur. Ne jamais modifier un identifiant déjà publié ni en créer un pour une simple correction. Pour un déploiement ordinaire, conserver le manifeste inchangé : l'identifiant déjà enregistré empêche la répétition de l'annonce. Le manifeste vide initial est volontaire.

La notification doit décrire les changements visibles par les relecteurs, sans données personnelles, détails internes ni promesses non livrées. Vérifier les résultats de CI/déploiement et distinguer un push accepté par le service d'une notification effectivement reçue sur le téléphone. La gestion manuelle existante reste disponible.

## Journal permanent des nouveautés

À chaque changement visible, ajouter dans `celestin-core/release-changelog.json` une entrée avec un identifiant unique stable, la date ISO, le scope `reviewer` (fonctionnalités du relecteur) ou `platform` (administration, atelier, site) et une note courte en français. Ajouter l'entrée dans le même commit que la fonctionnalité, sans modifier ni supprimer les anciennes. Ce journal alimente le bouton Actualiser de la gestion des versions et ne déclenche jamais de publication ou notification. La classification et l'annonce des versions officielles restent indépendantes, selon les règles précédentes.
