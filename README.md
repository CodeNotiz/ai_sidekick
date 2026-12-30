<p align="center">
  <img src="img/logo.svg" alt="" width="96" height="96">
</p>

<h1 align="center">Assistant (Mammouth.ai API) for Nextcloud</h1>

<p align="center">
  Chat, file analysis, text tools and image generation with <a href="https://mammouth.ai/">Mammouth AI</a>, right inside Nextcloud.
</p>

<p align="center">
  <b>English</b> · <a href="README.de.md">Deutsch</a> · <a href="README.fr.md">Français</a>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/chat-dark.png">
    <img src="docs/screenshots/chat-light.png" alt="Chat with an attached file, sample content" width="800">
  </picture>
</p>

This is a standalone app. It needs neither the Nextcloud Assistant nor the OpenAI integration.

> **Unofficial project.** This app is not made or endorsed by Mammouth AI. The name Mammouth belongs to Mammouth AI.

## Features

- **Chat** with any chat model Mammouth offers. Conversations are saved, answers appear as they are written, and you can stop or regenerate them.
- **Files:** attach files in the chat or choose *Ask Mammouth* in the Files menu.
- **Templates:** save instructions you use often and insert them into a message. Administrators can provide templates for everyone.
- **Search:** find chats by title and message text, in the app or with the Nextcloud search. The content of attached files is not searched.
- **Access to Nextcloud:** if you allow it, the assistant looks up events, contacts and files itself while answering. You choose which data it may search, and the answer shows what it looked up.
- **Changes after confirmation:** ask the assistant to create or move an event, add a contact or save a file. It shows exactly what it is about to write, and nothing happens until you confirm. It cannot delete or overwrite anything, change recurring events or change events with participants.
- **Save as a document:** save any answer as a text file or Word document (.docx) in Nextcloud with one click. Tables in an answer can also be saved as an Excel file (.xlsx), with real numbers, dates and simple formulas.
- **Calendar:** find the events in an answer, check them and add them to a Nextcloud calendar. Nothing is added without your confirmation, and nobody is invited.
- **Opens as a window** on top of the current page, so you do not have to leave your files or settings.
- **Text tools:** translate, rewrite, correct and summarize.
- **Images:** generated images are saved to your Nextcloud and tagged `Generated using AI`.
- **Costs:** the price of each answer is shown when Mammouth reports it.
- **One key per user:** everyone enters their own Mammouth API key and uses their own credit.
- **Languages:** English and 45 other translations, including right-to-left languages.

<details>
<summary>Screenshot of changes waiting for confirmation</summary>

![Event and Word document waiting for confirmation, sample content](docs/screenshots/actions.png)

</details>

<details>
<summary>Screenshot of the text tools</summary>

![Translating a text, sample content](docs/screenshots/text.png)

</details>

<details>
<summary>Screenshot of the window</summary>

![Assistant as a window over the Files app, sample content](docs/screenshots/window.png)

</details>

## Requirements

- Nextcloud 35
- PHP 8.3 or newer with the `curl` and `zip` extensions
- A Mammouth API key for each user, see [Get an API key](#get-an-api-key)
- Outgoing HTTPS access from the server to `api.mammouth.ai`

## Installation

Download `ai_sidekick.tar.gz` from the [latest release](https://github.com/CodeNotiz/ai_sidekick/releases/latest). The *Source code* archives do not run without a build.

### Docker

Replace `nextcloud` with the name of your container:

```bash
docker cp ai_sidekick.tar.gz nextcloud:/tmp/
docker exec nextcloud tar xzf /tmp/ai_sidekick.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/ai_sidekick
docker exec -u www-data nextcloud php occ app:enable ai_sidekick
```

### Without Docker

Run this in your Nextcloud folder. Adjust the apps folder and the web server user if yours differ:

```bash
sudo tar xzf /path/to/ai_sidekick.tar.gz -C apps
sudo chown -R www-data:www-data apps/ai_sidekick
sudo -u www-data php occ app:enable ai_sidekick
```

## Getting started

### Get an API key

The app uses the API of [mammouth.ai](https://mammouth.ai/). Every user needs their own account there:

1. Sign up at [mammouth.ai](https://mammouth.ai/).
2. Choose one of the three plans: Starter, Standard or Expert. They include monthly API credit. The cheapest plan is advertised from €10 per month, or about €12 including VAT (December 2026). See the [current prices](https://mammouth.ai/pricing).
3. Open the [API settings](https://mammouth.ai/app/account/settings/api) in your Mammouth account and create an API key. You can also buy more credit there.
4. Copy the key and enter it in the app as described below. Treat it like a password.

### First chat

1. Click the speech bubble icon in the header, to the left of the bell. The app has no entry in the app menu. The assistant opens as a window on top of the current page. The button next to the close button opens it as a full page.
2. Enter your API key. It is checked before it is saved.
3. Start a chat.

## User settings

Each user has their own settings:

| Setting | Default | Notes |
|---|---|---|
| Model for chat and text | `mammouth-recommended` | Can also be changed for each chat |
| Model for images | `gpt-image-2` | |
| Maximum answer length | 8192 tokens | 256 to 128000, some models allow less |
| Folder | `Mammouth` | Images go into a subfolder named in the user's language |
| Custom instructions | empty | Sent with every chat message, not used by the text tools or for images |

## Administration

Administrators find the *Assistant (Mammouth.ai API)* section in the administration settings. Changes are saved automatically and apply to all users:

| Setting | Default | Notes |
|---|---|---|
| Header icon, chats, file analysis, text tools, images, calendar, access to Nextcloud, changes in Nextcloud | on | Each can be turned off. Disabled features are blocked on the server too, saved chats stay readable |
| Default models, answer length and folder | see above | Apply to users who have not chosen their own settings |
| Allowed models | all | Separate lists for chat and text and for images. The default models are always allowed. New Mammouth models have to be added once a list is set |
| Instructions for all chats | empty | Take precedence over the users' instructions, `{user}` becomes the display name |
| Allow users to add their own instructions | on | |
| Templates for all users | none | Up to 50, shown in the chat next to the users' own templates |
| Create chat titles automatically | off | Needs an additional request per chat, paid from the credit of the user |
| Number of recent messages to send | 0 | 0 sends the whole conversation |

There is no shared API key. Every user needs their own.

<details>
<summary>Screenshot of the administration page</summary>

![Administration settings](docs/screenshots/administration.png)

</details>

You can also limit the app to certain groups:

```bash
php occ app:enable ai_sidekick --groups=staff
```

## Supported files

| Type | Formats |
|---|---|
| Documents | PDF, DOCX, ODT |
| Spreadsheets | XLSX, ODS |
| Presentations | PPTX, ODP |
| Text | Plain text, Markdown, CSV, JSON, XML, source code and similar |
| Images | PNG, JPEG, WebP, GIF, if the chosen model can read images |

Up to 10 files per message, 25 MB each. Only the first 300,000 characters of a very long file are used, and the chat shows when that happens. Scanned PDFs need text recognition (OCR) first.

## Privacy

- Messages, the chat history and attached files are sent to `api.mammouth.ai` for processing.
- With *Access to Nextcloud*, search results and file contents from the selected areas are also sent to `api.mammouth.ai`. The access is off until a user turns it on, and it covers only data that this user can open. The directory of Nextcloud users is not searched.
- The API key is stored encrypted and is never sent back to the browser in full.
- Chats are stored **unencrypted** in the Nextcloud database. They are removed when the user account is deleted.
- Files shared without download permission cannot be sent to Mammouth.

## Updating

### With the script

[`scripts/ai-sidekick-update.sh`](scripts/ai-sidekick-update.sh) does all the steps for Docker installations. It checks the package, backs up the old app files and restores them if replacing the files fails. Its messages are in German. Put it in the same folder as `ai_sidekick.tar.gz` on the Docker host and pass the package and the name of your container:

```bash
bash ai-sidekick-update.sh ai_sidekick.tar.gz nextcloud
```

### By hand

```bash
docker cp ai_sidekick.tar.gz nextcloud:/tmp/
docker exec nextcloud rm -rf /var/www/html/custom_apps/ai_sidekick
docker exec nextcloud tar xzf /tmp/ai_sidekick.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud chown -R www-data:www-data /var/www/html/custom_apps/ai_sidekick
docker exec -u www-data nextcloud php occ upgrade
```

Chats and settings are kept. Delete only the folder and do not use `occ app:remove` for updates.

### Switching from mammouth_assistant

Up to version 1.6.2 the app ID was `mammouth_assistant`. To Nextcloud, `ai_sidekick` is a new app. The update script installs it, copies chats, API keys, templates and settings, and disables the old app. To do it by hand, unpack the new app and run:

```bash
docker exec -u www-data nextcloud php occ app:enable ai_sidekick
docker exec -u www-data nextcloud php occ ai_sidekick:import-old-app
docker exec -u www-data nextcloud php occ app:disable mammouth_assistant
```

Then check that everything is there. After that you can delete the old app and its data. This cannot be undone:

```bash
docker exec -it -u www-data nextcloud php occ app:remove mammouth_assistant
docker exec -it -u www-data nextcloud php occ ai_sidekick:delete-data --old-app
```

### Removing the app

Disabling or removing the app keeps all chats and settings in the database. To delete them as well, run this command **before** removing the app. It asks for confirmation and cannot be undone. Files saved in Nextcloud are kept:

```bash
docker exec -it -u www-data nextcloud php occ ai_sidekick:delete-data
```

## Troubleshooting

**The icon is missing from the header.** Reload the page with Ctrl+F5 and check that the app is enabled for your group.

**"This model may not support access to Nextcloud."** Not every model can use tools, and Mammouth does not list which ones do. The default model `mammouth-recommended` worked in practice (December 2026). Choose another model or turn the access off below the message field.

**The window stays empty.** A reverse proxy is probably setting `X-Frame-Options: DENY` or a stricter `Content-Security-Policy`. Nextcloud itself sends `SAMEORIGIN`, which the window needs. The button for the full page always works.

**Answers appear all at once.** A reverse proxy is buffering the response. The app sends `X-Accel-Buffering: no`, which Nginx respects by default. Other proxies may need buffering turned off.

**"The answer reached the maximum length."** Increase the maximum answer length in the settings.

**Mammouth reports an error.** Used-up credit, limits and similar problems are shown to the user and not logged as errors. Please open an [issue](https://github.com/CodeNotiz/ai_sidekick/issues) for unexpected errors and include the entry from the Nextcloud log. Remove API keys and personal data first.

## Development

The backend is written in PHP, the interface in Vue 3 with the Nextcloud components. You need Composer and Node.js 22 or newer:

```bash
git clone https://github.com/CodeNotiz/ai_sidekick.git
cd ai_sidekick
composer install --no-dev
npm install
npm run build
```

`js/` and `vendor/` are created by the build and are not part of the repository. To create the package, run this in the parent folder:

```bash
tar czf ai_sidekick.tar.gz --exclude=node_modules --exclude=.git --exclude=.gitignore --exclude=.github --exclude=docs --exclude=scripts ai_sidekick
```

### Translations

Each language has a `.js` and a `.json` file with the same content in `l10n/`. The translations have not been reviewed by native speakers, so corrections are very welcome. If a language is missing, the app is shown in English.

## License

[AGPL-3.0-or-later](COPYING). The name Mammouth belongs to Mammouth AI and is not covered by this license. PDF files are read with [smalot/pdfparser](https://github.com/smalot/pdfparser) (LGPL-3.0), Markdown is parsed for Word and Excel files with [Parsedown](https://github.com/erusev/parsedown) (MIT).
