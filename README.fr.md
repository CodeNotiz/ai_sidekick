<p align="center">
  <img src="img/logo.svg" alt="" width="96" height="96">
</p>

<h1 align="center">Assistant (API de Mammouth.ai) pour Nextcloud</h1>

<p align="center">
  Discussions, analyse de fichiers, outils de texte et génération d'images avec <a href="https://mammouth.ai/">Mammouth AI</a>, directement dans Nextcloud.
</p>

<p align="center">
  <a href="README.md">English</a> · <a href="README.de.md">Deutsch</a> · <b>Français</b>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/chat-dark.png">
    <img src="docs/screenshots/chat-light.png" alt="Discussion avec un fichier joint, contenu d'exemple" width="800">
  </picture>
</p>

Cette application est autonome. Elle n'a besoin ni de Nextcloud Assistant ni de l'intégration OpenAI.

> **Projet non officiel.** Cette application n'est ni développée ni approuvée par Mammouth AI. Le nom Mammouth appartient à Mammouth AI.

## Fonctionnalités

- **Discussions** avec tous les modèles de chat proposés par Mammouth. Les conversations sont enregistrées, les réponses s'affichent au fur et à mesure et peuvent être arrêtées ou régénérées.
- **Fichiers :** joignez des fichiers à la discussion ou choisissez *Demander à Mammouth* dans le menu des fichiers.
- **Modèles de texte :** enregistrez les instructions que vous utilisez souvent et insérez-les dans un message. Les administrateurs peuvent en proposer à tous.
- **Recherche :** retrouvez une discussion par son titre ou le texte de ses messages, dans l'application ou avec la recherche de Nextcloud. Le contenu des fichiers joints n'est pas pris en compte.
- **Accès à Nextcloud :** si vous l'autorisez, l'assistant consulte lui-même les événements, les contacts et les fichiers pour répondre. Vous choisissez les données qu'il peut parcourir et la réponse indique ce qu'il a consulté.
- **Modifications après confirmation :** demandez à l'assistant de créer ou de déplacer un événement, d'ajouter un contact ou d'enregistrer un fichier. Il montre exactement ce qu'il va écrire et rien ne se passe sans votre confirmation. Il ne peut rien supprimer ni écraser, et ne modifie ni les événements récurrents ni ceux qui ont des participants.
- **Enregistrer comme document :** enregistrez une réponse en un clic dans Nextcloud, comme fichier texte ou document Word (.docx). Les tableaux d'une réponse peuvent aussi être enregistrés comme fichier Excel (.xlsx), avec de vrais nombres, des dates et des formules simples.
- **Calendrier :** repérez les événements dans une réponse, vérifiez-les et ajoutez-les à un calendrier Nextcloud. Rien n'est ajouté sans votre confirmation et personne n'est invité.
- **S'ouvre dans une fenêtre** au-dessus de la page actuelle, sans quitter vos fichiers ou vos paramètres.
- **Outils de texte :** traduire, reformuler, corriger et résumer.
- **Images :** les images générées sont enregistrées dans votre Nextcloud avec l'étiquette `Generated using AI`.
- **Coûts :** le prix de chaque réponse est affiché lorsque Mammouth le communique.
- **Une clé par utilisateur :** chacun saisit sa propre clé API Mammouth et utilise son propre crédit.
- **Langues :** l'anglais et 45 autres traductions, y compris des langues écrites de droite à gauche.

<details>
<summary>Capture d'écran de modifications à confirmer</summary>

![Événement et document Word en attente de confirmation, contenu d'exemple, en anglais](docs/screenshots/actions.png)

</details>

<details>
<summary>Capture d'écran des outils de texte</summary>

![Traduction d'un texte, contenu d'exemple](docs/screenshots/text.png)

</details>

<details>
<summary>Capture d'écran de la fenêtre</summary>

![Assistant dans une fenêtre au-dessus de l'application Fichiers, contenu d'exemple](docs/screenshots/window.png)

</details>

## Prérequis

- Nextcloud 35
- PHP 8.3 ou plus récent avec les extensions `curl` et `zip`
- Une clé API Mammouth par utilisateur, voir [Obtenir une clé API](#obtenir-une-clé-api)
- Un accès HTTPS sortant du serveur vers `api.mammouth.ai`

## Installation

Téléchargez `ai_sidekick.tar.gz` depuis la [dernière version publiée](https://github.com/CodeNotiz/ai_sidekick/releases/latest). Les archives *Source code* ne fonctionnent pas sans compilation.

### Docker

Remplacez `nextcloud` par le nom de votre conteneur :

```bash
docker cp ai_sidekick.tar.gz nextcloud:/tmp/
docker exec nextcloud tar xzf /tmp/ai_sidekick.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/ai_sidekick
docker exec -u www-data nextcloud php occ app:enable ai_sidekick
```

### Sans Docker

Exécutez ces commandes dans votre dossier Nextcloud. Adaptez le dossier des applications et l'utilisateur du serveur web si les vôtres sont différents :

```bash
sudo tar xzf /path/to/ai_sidekick.tar.gz -C apps
sudo chown -R www-data:www-data apps/ai_sidekick
sudo -u www-data php occ app:enable ai_sidekick
```

## Premiers pas

### Obtenir une clé API

L'application utilise l'API de [mammouth.ai](https://mammouth.ai/). Chaque utilisateur a besoin de son propre compte :

1. Inscrivez-vous sur [mammouth.ai](https://mammouth.ai/).
2. Choisissez l'un des trois forfaits : Starter, Standard ou Expert. Ils comprennent un crédit API mensuel. Le forfait le moins cher est annoncé à partir de 10 € par mois, soit environ 12 € TTC (décembre 2026). Consultez les [tarifs actuels](https://mammouth.ai/pricing).
3. Ouvrez les [paramètres API](https://mammouth.ai/app/account/settings/api) de votre compte Mammouth et créez une clé API. Vous pouvez aussi y acheter du crédit supplémentaire.
4. Copiez la clé et saisissez-la dans l'application comme indiqué ci-dessous. Traitez-la comme un mot de passe.

### Première discussion

1. Cliquez sur l'icône en forme de bulle dans la barre d'en-tête, à gauche de la cloche. L'application n'apparaît pas dans le menu des applications. L'assistant s'ouvre dans une fenêtre au-dessus de la page actuelle. Le bouton à côté du bouton de fermeture l'ouvre en pleine page.
2. Saisissez votre clé API. Elle est vérifiée avant d'être enregistrée.
3. Commencez une discussion.

## Paramètres utilisateur

Chaque utilisateur a ses propres paramètres :

| Paramètre | Valeur par défaut | Remarques |
|---|---|---|
| Modèle pour les discussions et les textes | `mammouth-recommended` | Modifiable aussi pour chaque discussion |
| Modèle pour les images | `gpt-image-2` | |
| Longueur maximale de la réponse | 8192 jetons | De 256 à 128000, certains modèles en autorisent moins |
| Dossier | `Mammouth` | Les images vont dans un sous-dossier nommé dans la langue de l'utilisateur |
| Instructions personnalisées | vide | Envoyées avec chaque message de discussion, pas utilisées pour les outils de texte ni pour les images |

## Administration

Les administrateurs trouvent la section *Assistant (API de Mammouth.ai)* dans les paramètres d'administration. Les modifications sont enregistrées automatiquement et s'appliquent à tous les utilisateurs :

| Paramètre | Valeur par défaut | Remarques |
|---|---|---|
| Icône dans la barre d'en-tête, discussions, analyse de fichiers, outils de texte, images, calendrier, accès à Nextcloud, modifications dans Nextcloud | activé | Chaque élément peut être désactivé. Les fonctions désactivées sont aussi bloquées sur le serveur, les discussions enregistrées restent lisibles |
| Modèles, longueur de réponse et dossier par défaut | voir ci-dessus | S'appliquent aux utilisateurs qui n'ont pas choisi leurs propres paramètres |
| Modèles autorisés | tous | Listes distinctes pour les discussions et les textes, et pour les images. Les modèles par défaut sont toujours autorisés. Dès qu'une liste est définie, les nouveaux modèles de Mammouth doivent y être ajoutés |
| Instructions pour toutes les discussions | vide | Priment sur les instructions des utilisateurs, `{user}` est remplacé par le nom affiché |
| Autoriser les utilisateurs à ajouter leurs propres instructions | activé | |
| Modèles de texte pour tous les utilisateurs | aucun | Jusqu'à 50, affichés dans la discussion à côté des modèles de texte personnels |
| Créer automatiquement les titres des discussions | désactivé | Nécessite une requête supplémentaire par discussion, prélevée sur le crédit de l'utilisateur |
| Nombre de messages récents à envoyer | 0 | 0 envoie toute la conversation |

Il n'y a pas de clé API commune. Chaque utilisateur a besoin de la sienne.

<details>
<summary>Capture d'écran de la page d'administration</summary>

![Paramètres d'administration, en anglais](docs/screenshots/administration.png)

</details>

Vous pouvez aussi limiter l'application à certains groupes :

```bash
php occ app:enable ai_sidekick --groups=staff
```

## Fichiers pris en charge

| Type | Formats |
|---|---|
| Documents | PDF, DOCX, ODT |
| Feuilles de calcul | XLSX, ODS |
| Présentations | PPTX, ODP |
| Texte | Texte brut, Markdown, CSV, JSON, XML, code source et formats similaires |
| Images | PNG, JPEG, WebP, GIF, si le modèle choisi sait lire les images |

Jusqu'à 10 fichiers par message, 25 Mo chacun. Seuls les 300 000 premiers caractères d'un fichier très long sont utilisés, et la discussion le signale. Les PDF numérisés nécessitent d'abord une reconnaissance de texte (OCR).

## Confidentialité

- Les messages, l'historique de la discussion et les fichiers joints sont envoyés à `api.mammouth.ai` pour y être traités.
- Avec l'*accès à Nextcloud*, les résultats de recherche et le contenu des fichiers des domaines sélectionnés sont aussi envoyés à `api.mammouth.ai`. L'accès est désactivé tant que l'utilisateur ne l'active pas et ne couvre que les données que cet utilisateur peut ouvrir. L'annuaire des utilisateurs de Nextcloud n'est pas parcouru.
- La clé API est stockée chiffrée et n'est jamais renvoyée en entier au navigateur.
- Les discussions sont stockées **non chiffrées** dans la base de données de Nextcloud. Elles sont supprimées en même temps que le compte utilisateur.
- Les fichiers partagés sans autorisation de téléchargement ne peuvent pas être envoyés à Mammouth.

## Mise à jour

### Avec le script

[`scripts/ai-sidekick-update.sh`](scripts/ai-sidekick-update.sh) effectue toutes les étapes pour les installations Docker. Il vérifie l'archive, sauvegarde les anciens fichiers de l'application et les restaure si le remplacement échoue. Ses messages sont en allemand. Placez-le dans le même dossier que `ai_sidekick.tar.gz` sur l'hôte Docker et indiquez l'archive et le nom de votre conteneur :

```bash
bash ai-sidekick-update.sh ai_sidekick.tar.gz nextcloud
```

### À la main

```bash
docker cp ai_sidekick.tar.gz nextcloud:/tmp/
docker exec nextcloud rm -rf /var/www/html/custom_apps/ai_sidekick
docker exec nextcloud tar xzf /tmp/ai_sidekick.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/ai_sidekick
docker exec -u www-data nextcloud php occ upgrade
```

Les discussions et les paramètres sont conservés. Supprimez uniquement le dossier et n'utilisez pas `occ app:remove` pour les mises à jour.

### Passer de mammouth_assistant à ai_sidekick

Jusqu'à la version 1.6.2, l'identifiant de l'application était `mammouth_assistant`. Pour Nextcloud, `ai_sidekick` est une nouvelle application. Le script de mise à jour l'installe, copie les discussions, les clés API, les modèles de texte et les paramètres, puis désactive l'ancienne application. À la main, après avoir extrait la nouvelle application :

```bash
docker exec -u www-data nextcloud php occ app:enable ai_sidekick
docker exec -u www-data nextcloud php occ ai_sidekick:import-old-app
docker exec -u www-data nextcloud php occ app:disable mammouth_assistant
```

Vérifiez ensuite que tout est là. Vous pouvez alors supprimer l'ancienne application et ses données. Cette action est irréversible :

```bash
docker exec -it -u www-data nextcloud php occ app:remove mammouth_assistant
docker exec -it -u www-data nextcloud php occ ai_sidekick:delete-data --old-app
```

### Supprimer l'application

La désactivation et la suppression de l'application conservent toutes les discussions et tous les paramètres dans la base de données. Pour les supprimer aussi, exécutez cette commande **avant** de supprimer l'application. Elle demande une confirmation et ne peut pas être annulée. Les fichiers enregistrés dans Nextcloud sont conservés :

```bash
docker exec -it -u www-data nextcloud php occ ai_sidekick:delete-data
```

## Dépannage

**L'icône n'apparaît pas dans la barre d'en-tête.** Rechargez la page avec Ctrl+F5 et vérifiez que l'application est activée pour votre groupe.

**« Ce modèle ne prend peut-être pas en charge l'accès à Nextcloud. »** Tous les modèles ne savent pas utiliser des outils et Mammouth n'indique pas lesquels en sont capables. Le modèle par défaut `mammouth-recommended` a fonctionné en pratique (décembre 2026). Choisissez un autre modèle ou désactivez l'accès sous le champ de message.

**La fenêtre reste vide.** Un proxy inverse définit probablement `X-Frame-Options: DENY` ou une `Content-Security-Policy` plus stricte. Nextcloud envoie `SAMEORIGIN`, dont la fenêtre a besoin. Le bouton de pleine page fonctionne toujours.

**Les réponses s'affichent d'un seul coup.** Un proxy inverse met la réponse en mémoire tampon. L'application envoie `X-Accel-Buffering: no`, que Nginx respecte par défaut. Pour d'autres proxys, il peut être nécessaire de désactiver la mise en mémoire tampon.

**« La réponse a atteint la longueur maximale. »** Augmentez la longueur maximale de la réponse dans les paramètres.

**Mammouth signale une erreur.** Les problèmes comme un crédit épuisé ou une limite atteinte sont affichés à l'utilisateur et ne sont pas consignés comme erreurs dans le journal. En cas d'erreur inattendue, ouvrez une [issue](https://github.com/CodeNotiz/ai_sidekick/issues) et joignez l'entrée du journal de Nextcloud. Retirez d'abord les clés API et les données personnelles.

## Développement

Le backend est écrit en PHP, l'interface en Vue 3 avec les composants Nextcloud. Il faut Composer et Node.js 22 ou plus récent :

```bash
git clone https://github.com/CodeNotiz/ai_sidekick.git
cd ai_sidekick
composer install --no-dev
npm install
npm run build
```

`js/` et `vendor/` sont créés lors de la compilation et ne font pas partie du dépôt. Pour créer l'archive, exécutez cette commande dans le dossier parent :

```bash
tar czf ai_sidekick.tar.gz --exclude=node_modules --exclude=.git --exclude=.gitignore --exclude=.github --exclude=docs --exclude=scripts ai_sidekick
```

### Traductions

Chaque langue a un fichier `.js` et un fichier `.json` au contenu identique dans `l10n/`. Les traductions, y compris cette page, n'ont pas été relues par des locuteurs natifs. Les corrections sont donc les bienvenues. Si une langue manque, l'application s'affiche en anglais.

## Licence

[AGPL-3.0-or-later](COPYING). Le nom Mammouth appartient à Mammouth AI et n'est pas couvert par cette licence. Les fichiers PDF sont lus avec [smalot/pdfparser](https://github.com/smalot/pdfparser) (LGPL-3.0), le Markdown des fichiers Word et Excel avec [Parsedown](https://github.com/erusev/parsedown) (MIT).
