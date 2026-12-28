# Cripay for FusionCMS

Crypto payment gateway for FusionCMS. Accept USDT, USDC and Bitcoin payments for World of Warcraft private and emulated servers running the FusionCMS website. This is a FusionCMS module (`donate_cripay`) that sells donation points (DP) packages paid in crypto: the player picks a package, pays in crypto on Cripay's checkout, and the donation points are added to the account once, after the payment is confirmed by Cripay's signed webhook. A repeated webhook never adds them twice. Payments go straight to the server owner's own wallet.

- Product page: https://cripay.app/for/fusioncms
- Setup guide: https://docs.cripay.app/docs/plugins/fusioncms
- Download: https://cripay.app/downloads/cripay-fusioncms.zip

## Install

1. Copy `application/modules/donate_cripay/` into the same path of your FusionCMS install and enable it from the FusionCMS admin panel.
2. Create a test API key and a webhook in the Cripay console, then follow the setup guide to paste them into the module settings.
3. Test a purchase in test mode with the checkout's simulator, then switch to your live key and payout wallet.

All servers using Cripay pay a 0.5% fee per confirmed payment, with no monthly fee.

## License

MIT. See [LICENSE](LICENSE).

Cripay is not affiliated with, endorsed by or sponsored by FusionCMS, Blizzard Entertainment or World of Warcraft. FusionCMS is named here only as the software this module is compatible with.
