# Advanced EU Compliance

Helps European shops to comply with e-commerce laws. The module links legal CMS pages to the checkout and to the
emails of the shop, and shows legal labels next to the prices.

## Send the terms with the order confirmation

1. Create a CMS page for each legal text and fill it in for every language and shop.
2. Choose that page under "Legal content management" and save.
3. Tick the texts at "Order conf" under "Email content inclusion" and save.
4. Switch on "Legal texts as PDF attachment" under "Features". It is on for new installations and off after an upgrade.

The full manual is at the bottom of the module settings page.

## How it works

- Each linked page is attached as its own PDF file, next to the invoice if there is one. "One PDF for all legal texts"
  puts them in one file instead: the terms first, the revocation form last, each on a new page.
- The PDF uses the shop and language of the email, with the invoice logo or shop logo. Images in the page are left out.
- Shortcodes are replaced: `[page controller="contact"]text[/page]` becomes a link to that page, any other
  `[code]text[/code]` keeps only its text.
- A PDF is made once and kept in `cache/advancedeucompliance/`. It is made again when the text, the logo or the shop
  name changes, so the order confirmation does not wait for it. Files not used for 30 days are removed.
- An empty page falls back to the default language of the shop. When there is no text at all, a warning is logged.
- If a PDF cannot be made, the text is added at the bottom of the email and a warning is logged.
- Multistore: open the settings for one shop or shop group to choose a different CMS page there. The links between texts
  and emails are the same for all shops.

The PDF attachment needs the core hook `actionEmailSendBefore`. Without it the texts are added to the email as before.

## Translations

English and Dutch are kept up to date in this module. Other languages come from the thirty bees language packs.
