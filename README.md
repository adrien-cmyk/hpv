# Hôtel de la Poste Verbier · Second-home status

Static one-page sales site for the four apartments with second-home status (RS01–RS04).
No build step: open `index.html`, or serve the folder (GitHub Pages works as is).

## Content
Everything is in the `A` array at the bottom of `index.html` (rooms, areas, building, levels, images).
Images and plans were extracted from `HPV_Brochure_vente_RS_ANG_v4.pdf` into `assets/img/`.

- **Reserved status** is hidden for now. Set `reserved:true` on an apartment to show the "Reserved" label again.
- **Font**: Jost (Google Fonts) stands in for the brochure's Brandon Grotesque.

## Enquiry form
Enquiries are emailed to `info@cp3.ch` through FormSubmit (`ENDPOINT` in `index.html`).
The first enquiry sent from the live site triggers an activation email to that address:
CP Immobilier must click the link once, otherwise no enquiry is delivered.
If sending fails, the visitor is shown the email address and phone number instead.
