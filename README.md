# Directorist Location Search and Upload Recovery Hotfix

This temporary WordPress plugin applies three changes to the existing Directorist forms.

- State abbreviations, state names, and equivalent map suggestions match the same saved addresses. US state and country searches ignore the radius.
- ZIP codes and street addresses use the selected radius when the configured map provider can resolve their coordinates. Unqualified five-digit codes are treated as US ZIP codes. Include the country when searching another country's postcode.
- Authenticated image uploads that return WordPress's `rest_cookie_invalid_nonce` error attempt a single nonce refresh and retry. If the login session has ended, the form stays open and prompts the member to sign in. If some photos finished uploading before the error, remove and re-add the selected photos before trying again.

Requires Directorist. Tested with Directorist 8.13.1 on WordPress and PHP 8.2, with Pricing Plans and the earlier image-upload and FAQ hotfix active.

## Install

1. Download the ZIP asset from the GitHub release.
2. Go to **Plugins → Add New Plugin → Upload Plugin**, upload the ZIP, and activate it.
3. Keep Directorist active. The earlier Pricing Plans image-upload and FAQ hotfix addresses separate issues and can stay active.

Search results for a state or country depend on each listing's saved address identifying that region. ZIP codes are optional in a listing's address. Radius searches and map markers use coordinates.

Deactivate this hotfix to return to the installed Directorist version's behavior. When Directorist includes the upstream changes, follow that release's setup instructions.

License GPL-2.0-or-later.
