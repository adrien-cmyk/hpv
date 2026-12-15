# Hôtel de la Poste Verbier · Second-home status

Static one-page sales site for the four apartments with second-home status (RS01–RS04).
No build step: open `index.html`, or serve the folder (GitHub Pages works as is).

## Content
All content is plain HTML in `index.html` (one `<section class="apt">` per apartment), so it can be edited
by hand or with the Atelier below. The script at the bottom only adds behaviour (floor switch, gallery, form).
Images and plans were extracted from `HPV_Brochure_vente_RS_ANG_v4.pdf` into `assets/img/`.

- **Reserved status** is hidden for now. To show it, add the class `res` to the apartment's card and a
  `<span class="tag">Reserved</span>`, or just edit the wording in the Atelier.
- **Font**: Jost (Google Fonts) stands in for the brochure's Brandon Grotesque.

## Enquiry form
Enquiries are emailed to `info@cp3.ch` through FormSubmit (`ENDPOINT` in `index.html`).
The first enquiry sent from the live site triggers an activation email to that address:
CP Immobilier must click the link once, otherwise no enquiry is delivered.
If sending fails, the visitor is shown the email address and phone number instead.

## Atelier (local CMS)
The `atelier/` folder is the Villa Tokay CMS, adapted to this one-page site. It runs **only on your Mac**:
it rewrites `index.html` in place, then you commit and push, and GitHub Pages publishes.
It is excluded from the published site by `_config.yml`.

1. Install PHP 8.4 or newer once: `brew install php`
2. Double-click `atelier.command` (or run `./atelier.command`). It opens http://127.0.0.1:8484/atelier/ once the server answers
3. First launch: choose a password (10+ characters). It is stored hashed in `data/` (git-ignored).
4. Click a text, an image or a link to edit it, then **Enregistrer**. **Blocs** moves, duplicates or deletes
   sections; **Versions** restores an earlier state; **Photos** uploads images into `assets/media/`.
5. Commit and push the changes (`index.html`, `assets/media/`).
