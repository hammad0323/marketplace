# Currencies, country prices and Meta Pixel

## How prices work

- **PKR is the base currency.** Every product price, delivery rate and coupon amount is entered in PKR.
- Visitors see the currency of **their country**: Pakistan → PKR, USA → US$, Canada → CA$, UAE → AED, UK → £.
  Visitors from any other country see the *fallback* currency (US$ by default).
- Visitors can also pick a currency from the selector in the header. Their choice is remembered.
- Search engines (Google etc.) always see PKR, so your indexed prices stay stable.

### Two ways to price a product abroad

1. **Automatic** – leave the currency boxes empty. The PKR price is divided by the exchange rate and rounded
   (e.g. Rs. 8,500 ÷ 280 = US$30).
2. **Your own price** – Admin → Products → edit → *Pricing & stock* → **Prices by currency**. Type e.g. `40` in
   the USD box and US visitors see US$40, whatever the exchange rate. The grey number in an empty box shows the
   automatic price.

## Admin → Settings → Currencies & country prices

- **Exchange rate**: "1 USD = how many PKR?". The starting rates (280, 205, 76, 355) are placeholders —
  set today's rates before launch and review them regularly. They are not updated automatically.
- **Rounding**: whole numbers (US$40), .99 endings (US$39.99) or exact.
- **Countries**: two-letter codes that see this currency, e.g. `AE` for UAE, `SA, QA` if you add those.
- **Add currency**: e.g. SAR (Saudi Riyal) with country SA.
- **Detecting the country**: the most accurate free option is to put the site behind **Cloudflare** — it tells
  the site each visitor's country. Without it the site uses the hosting server's country header (if any) and
  then the time zone of the visitor's device (e.g. Asia/Karachi → Pakistan). If the country still can't be
  told, the visitor sees PKR. (The browser language is not used: most browsers in Pakistan say "English (US)".) Optionally it can ask ipapi.co (sends the visitor's IP address to that service;
  mention this in your privacy policy if you turn it on).

## Delivery and payment for customers abroad

- Checkout now asks for the **country**. International delivery uses the zone *International (USA, Canada,
  UAE, UK)* in Admin → Shipping (Rs. 7,000, 7–14 days to start — change it). Add or remove countries there
  with two-letter codes; `ZZ` means "every other country".
- **Cash on delivery, JazzCash, Easypaisa and the card page only accept PKR**, so they are hidden for other
  currencies. Customers abroad use **Bank transfer / payment link**:
  1. The customer places the order; it is saved as *Pending* in their currency.
  2. You get an email. Send them your bank details or a payment link (for example a PayPal, Wise or Payoneer
     request) for the exact amount shown.
  3. When the money arrives, open the order → *Payment & transactions* → **Mark payment received**.
  You can change the text customers see, and which currencies it is offered for, in Admin → Payments.
- Each order keeps the currency and exchange rate it was placed with. The dashboard and reports convert
  everything back to PKR.

## Meta (Facebook / Instagram) Pixel

Admin → SEO → *Indexing, verification & analytics* → **Meta Pixel ID**. Paste the number from Meta Events
Manager (Data sources → your Pixel). Leave it empty to switch the Pixel off.

The store then sends these events automatically, with the real price and currency:

| Event | When |
|---|---|
| PageView | every page |
| ViewContent | a product page is opened |
| AddToCart | an item is added to the bag |
| InitiateCheckout | the checkout page is opened |
| Purchase | once per order — straight away for COD and bank transfer, after verification for online payments |

Do not also paste Meta's Pixel code into "Additional head scripts", or every event is counted twice.
Check it works with the **Meta Pixel Helper** browser extension or *Test events* in Events Manager.

## Upgrading a live site

1. Upload the changed files.
2. phpMyAdmin → your database → SQL → run `install/upgrade-2026-12-currencies-pixel.sql` once.
3. Admin → Settings → Currencies: set real exchange rates. Admin → Shipping: check the international rate.

## Delivery charges by country

Admin → Settings → **Delivery zones**. Each zone lists its countries (two-letter codes such as `AE`, `US`, `CA`, `GB`; Pakistan is the default zone).

- **Charge** of `0` means free delivery.
- **Free over** makes delivery free once the order reaches that amount.
- **Amounts are in** sets the currency of the charge and "free over" amount. The UAE zone uses **AED** (charge 25, free over 150), so UAE customers see exactly AED 25 and AED 150. Customers who pay in another currency see them converted.
- The product page and the bag tell visitors the delivery rule for their own country, detected from their IP address.
