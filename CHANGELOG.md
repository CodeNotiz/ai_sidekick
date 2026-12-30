# Changelog

[Deutsch](CHANGELOG.de.md) · [Français](CHANGELOG.fr.md)

## 1.8.2 – 2026-12-30

- The assistant can now **create and change events, create contacts and save new files**. It shows every detail first, and nothing is changed until you confirm it. Deleting and overwriting are not possible
- **Save answers as a Word document** (.docx) or text file, and tables as an **Excel file** (.xlsx)
- The new files can be Word documents, Excel, text, Markdown or CSV files
- New switch *Changes in Nextcloud* for administrators

## 1.7.0 – 2026-12-28

- **New app ID `ai_sidekick`** (previously `mammouth_assistant`). To Nextcloud this is a new app. The name shown to users stays the same
- New command `occ ai_sidekick:import-old-app` copies chats, API keys, templates and settings from the old app. The update script runs it for you
- `occ ai_sidekick:delete-data --old-app` deletes what the old app has left behind

## 1.6.2 – 2026-12-28

- The app is now called "Assistant (Mammouth.ai API)" and has its own logo. The app ID, chats and settings stay the same
- New command `occ mammouth_assistant:delete-data` to delete all data before removing the app
- The file search only uses public Nextcloud interfaces
- The README explains how to get an API key
- Extended app description, also in French, with screenshots

## 1.6.0 – 2026-12-28

- The assistant can search your calendars, contacts and files while answering, and read text files, PDF and office documents. You choose the data in the chat, everything is off at first. The access is read-only
- Answers show what was looked up. Each round of lookups is one additional request, the displayed cost includes all of them
- Administrators can turn the access off

## 1.5.0 – 2026-12-28

- Clicking the Mammouth icon opens the assistant as a window on top of the current page, and so does *Ask Mammouth* in the Files menu. Answers continue while the window is closed
- Events from an answer can be added to a Nextcloud calendar after you have checked them. This needs one additional request, paid from the user's credit. Administrators can turn the feature off

## 1.4.0 – 2026-12-27

- Templates for frequently used instructions: create your own and insert them into the message in the chat. Administrators can provide templates for all users
- Search chats by title and message text, in the app and in the Nextcloud search. Results open at the matching message

## 1.3.0 – 2026-12-26

- Administrators can choose which models are allowed, separately for chat and text and for images. The restriction is also enforced on the server
- The app now uses the model type that Mammouth provides for some of its models. New models that cannot be used in the app are hidden even if their name is unknown
- The model list on the administration page now loads without your own API key

## 1.2.1 – 2026-12-26

- Decision models such as `d1.3-ultra` and `clef-2` no longer appear in the chat model list

## 1.2.0 – 2026-12-26

- Separate page in the administration settings
- Header icon, chats, file analysis, text tools and images can be turned off individually
- Defaults for models, answer length and folder
- Instructions for all chats, and users' own instructions can be blocked
- Chat titles can optionally be created by the model
- The number of messages sent along can be limited

## 1.1.1 – 2026-12-26

- "Assistant" below the Mammouth lettering on the start page, in the user's language

## 1.1.0 – 2026-12-26

- Interface in English and 45 more language versions, including right-to-left
- Icon in the header to the left of the bell instead of an entry in the app menu
- Mammouth logos for the light and dark themes
- Generated images are tagged "Generated using AI"

## 1.0.0 – 2026-12-26

- First version with chat, text tools, file analysis and image generation
