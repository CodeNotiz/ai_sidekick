# Journal des modifications

[English](CHANGELOG.md) · [Deutsch](CHANGELOG.de.md)

## 1.8.2 – 2026-12-30

- L'assistant peut maintenant **créer et modifier des événements, créer des contacts et enregistrer de nouveaux fichiers**. Il montre d'abord tous les détails et rien n'est modifié sans votre confirmation. Il est impossible de supprimer ou d'écraser quoi que ce soit
- **Enregistrer les réponses comme document Word** (.docx) ou fichier texte, et les tableaux comme **fichier Excel** (.xlsx)
- Les nouveaux fichiers peuvent être des documents Word ou des fichiers Excel, texte, Markdown ou CSV
- Nouveau réglage *Modifications dans Nextcloud* pour les administrateurs

## 1.7.0 – 2026-12-28

- **Nouvel identifiant `ai_sidekick`** (auparavant `mammouth_assistant`). Pour Nextcloud, c'est une nouvelle application. Le nom affiché reste le même
- Nouvelle commande `occ ai_sidekick:import-old-app`, qui copie les discussions, les clés API, les modèles de texte et les paramètres de l'ancienne application. Le script de mise à jour s'en charge automatiquement
- `occ ai_sidekick:delete-data --old-app` supprime ce que l'ancienne application a laissé

## 1.6.2 – 2026-12-28

- L'application s'appelle désormais « Assistant (API de Mammouth.ai) » et a son propre logo. L'identifiant, les discussions et les paramètres restent les mêmes
- Nouvelle commande `occ mammouth_assistant:delete-data` pour supprimer toutes les données avant de retirer l'application
- La recherche de fichiers n'utilise plus que des interfaces publiques de Nextcloud
- Le README explique comment obtenir une clé API
- Description de l'application plus complète, aussi en français et avec des captures d'écran

## 1.6.0 – 2026-12-28

- L'assistant peut parcourir vos calendriers, contacts et fichiers pour répondre, et lire les fichiers texte, PDF et les documents bureautiques. Vous choisissez les données dans la discussion, tout est désactivé au départ. L'accès est en lecture seule
- Les réponses indiquent ce qui a été consulté. Chaque série de recherches est une requête supplémentaire, le coût affiché les comprend toutes
- Les administrateurs peuvent désactiver l'accès

## 1.5.0 – 2026-12-28

- Un clic sur l'icône Mammouth ouvre l'assistant dans une fenêtre au-dessus de la page actuelle, tout comme *Demander à Mammouth* dans le menu des fichiers. Les réponses continuent pendant que la fenêtre est fermée
- Les événements d'une réponse peuvent être ajoutés à un calendrier Nextcloud après vérification. Cela nécessite une requête supplémentaire, prélevée sur le crédit de l'utilisateur. Les administrateurs peuvent désactiver cette fonction

## 1.4.0 – 2026-12-27

- Modèles de texte pour les instructions fréquentes : créez les vôtres et insérez-les dans le message. Les administrateurs peuvent en proposer à tous les utilisateurs
- Recherche dans les titres et les messages des discussions, dans l'application et dans la recherche de Nextcloud. Les résultats s'ouvrent au message correspondant

## 1.3.0 – 2026-12-26

- Les administrateurs peuvent définir les modèles autorisés, séparément pour les discussions et les textes et pour les images. La restriction s'applique aussi sur le serveur
- L'application utilise désormais le type de modèle que Mammouth indique pour une partie de ses modèles. Les nouveaux modèles inutilisables sont ainsi masqués même si leur nom est inconnu
- La liste des modèles de la page d'administration se charge désormais sans clé API personnelle

## 1.2.1 – 2026-12-26

- Les modèles de décision comme `d1.3-ultra` et `clef-2` n'apparaissent plus dans la liste des modèles de discussion

## 1.2.0 – 2026-12-26

- Page dédiée dans les paramètres d'administration
- L'icône dans la barre d'en-tête, les discussions, l'analyse de fichiers, les outils de texte et les images peuvent être désactivés séparément
- Valeurs par défaut pour les modèles, la longueur de réponse et le dossier
- Instructions pour toutes les discussions, les instructions des utilisateurs peuvent être bloquées
- Les titres des discussions peuvent être créés automatiquement par le modèle
- Le nombre de messages envoyés peut être limité

## 1.1.1 – 2026-12-26

- « Assistant » sous le logo Mammouth de la page d'accueil, dans la langue de l'utilisateur

## 1.1.0 – 2026-12-26

- Interface en anglais et dans 45 autres versions linguistiques, y compris de droite à gauche
- Icône dans la barre d'en-tête à gauche de la cloche au lieu d'une entrée dans le menu des applications
- Logos Mammouth pour les thèmes clair et sombre
- Les images générées reçoivent l'étiquette « Generated using AI »

## 1.0.0 – 2026-12-26

- Première version avec discussions, outils de texte, analyse de fichiers et génération d'images
