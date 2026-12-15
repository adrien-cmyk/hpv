# Hôtel de la Poste Verbier · Second-home status

Static sales site for the four apartments with second-home status (RS01–RS04).
No build step: open `index.html`, or serve the folder (GitHub Pages works as is).

## Content
Pages (plain HTML, editable by hand or in the Atelier):

| Page | File |
| --- | --- |
| Home: the two residence types (RS, HO coming soon) | `index.html` |
| The four apartments + "Everything on your doorstep" | `residences/index.html` |
| One page per apartment: plan, renders, enquiry form | `rs01/` … `rs04/index.html` |

Shared style and behaviour live in `assets/site.css` and `assets/site.js`; every page ends with the same footer.
Images and plans come from `HPV_Brochure_vente_RS_ANG_v4_double (2).pdf` (spreads, no reassembly), in `assets/img/`.
"About the hotel" is hidden: it is commented out in the header of `index.html`.

- **Reserved status** is hidden for now. To show it, add the class `res` to the apartment's card in `residences/index.html` and a
  `<span class="tag">Reserved</span>`, or just edit the wording in the Atelier.
- **Font**: Jost (Google Fonts) stands in for the brochure's Brandon Grotesque.

## Enquiry form
Enquiries are emailed to `info@cp3.ch` through FormSubmit (`ENDPOINT` in `assets/site.js`).
The first enquiry sent from the live site triggers an activation email to that address:
CP Immobilier must click the link once, otherwise no enquiry is delivered.
If sending fails, the visitor is shown the email address and phone number instead.

## Atelier (local CMS)
The `atelier/` folder is the Villa Tokay CMS, adapted to this site. It runs **only on your Mac**:
it rewrites the page files (`index.html`, `rs01/index.html`…) in place, then you commit and push, and GitHub Pages publishes.
It is excluded from the published site by `_config.yml`.

1. Install PHP 8.4 or newer once: `brew install php`
2. Double-click `atelier.command` (or run `./atelier.command`). It opens http://127.0.0.1:8484/atelier/ once the server answers
3. First launch: choose a password (10+ characters). It is stored hashed in `data/` (git-ignored).
4. Click a text, an image or a link to edit it, then **Enregistrer**. **Blocs** moves, duplicates or deletes
   sections; **Versions** restores an earlier state; **Photos** uploads images into `assets/media/`.
5. Commit and push the changes (the edited `index.html` files and `assets/media/`).

## Hosting on Infomaniak (hoteldelaposteverbier.ch)
`.github/workflows/deploy-infomaniak.yml` uploads the site over FTPS on every push to `main`
(only changed files; the Atelier, README and config files are left out). It can also be run by hand
from Actions > Deploy to Infomaniak > Run workflow. Repository secrets it needs:
`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_SERVER_DIR` (e.g. `/sites/hoteldelaposteverbier.ch/`).
FormSubmit asks CP Immobilier to confirm once more the first time a form is sent from a new domain.
