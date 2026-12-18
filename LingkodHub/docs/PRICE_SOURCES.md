# Where the service price ranges come from

Each service in `database/seeders/data/service_catalog.json` has a typical range (`min_price` to `max_price`) and a
typical price (`base_price`). Providers must set their own price inside the range. For services booked as an
inspection, the range is what the repair usually costs, and providers set their inspection fee inside
`inspection_min_price` to `inspection_max_price`.

The ranges were checked against published rates in December 2026, and 16 services were updated. No official Davao
price list exists, so the figures come from:

- **Davao City:** one Davao home-services company's own published rates (handledph.com, updated August 2026), for
  aircon work and house cleaning.
- **The Philippines as a whole:** estimate pages from handld.org, for plumbing and electrical work. Their figures are
  researched estimates, not real quotes. Their Manila figures are reduced by 25%, because the same site says Metro
  Manila prices run 30–50% above provincial ones.

Treat these as typical market rates, not exact prices. Ranges are rounded to the nearest ₱50.

## Updated services

| Service | Range (₱) | Typical (₱) | Based on |
|---|---|---|---|
| Leak Repair (repair after inspection) | 400–1,700 | 900 | Minor plumbing repair in Davao: ₱400–1,700, typical ₱920 (handld.org) |
| Faucet Repair, per faucet | 400–1,700 | 900 | Same: faucet replacement, leak fix, flush repair |
| Toilet Repair, per toilet | 400–1,700 | 900 | Same row (flush repair) |
| Drain Cleaning, per drain | 600–2,900 | 1,150 | Unclogging in Davao: ₱580–2,900, typical ₱1,150 (handld.org) |
| Outlet Repair, per outlet | 250–1,050 | 500 | Outlet/switch/breaker replacement in Manila ₱350–1,400 (typical ₱690), reduced by 25% (handld.org) |
| Switch Replacement, per switch | 250–1,050 | 500 | Same row |
| Breaker Replacement, per breaker | 250–1,050 | 500 | Same row |
| Deep Cleaning | 1,500–8,000 | 3,000 | Davao: studio ₱1,500–2,500, 1–2 bedrooms ₱2,500–4,000, house ₱4,500–8,000+ (handledph.com) |
| Move-In Cleaning | 2,000–5,500 | 3,500 | Davao move-in/move-out: ₱2,000–5,500 (handledph.com) |
| Move-Out Cleaning | 2,000–5,500 | 3,500 | Same |
| Window-Type Aircon Cleaning, per aircon | 500–800 | 650 | Davao: ₱500–800 (handledph.com) |
| Split-Type Aircon Cleaning, per aircon | 800–2,500 | 1,200 | Davao: basic ₱800–1,200, full pull-down ₱1,500–2,500 (handledph.com) |
| Aircon Inspection | 300–500 | 400 | Davao aircon diagnosis fee: ₱300–500 (handledph.com) |
| Freon Recharge, per aircon | 1,500–4,000 | 2,200 | Cebu: R32 ₱1,500–2,800, R410A ₱2,500–4,000 (liveinph.com); Manila split from ₱1,500 (arcticairmanila.ph). Includes the refrigerant. |
| Compressor Repair (repair after inspection) | 800–18,000 | 3,000 | Davao: fixes for symptoms like "won't start" or "trips the breaker" ₱800–4,000; full compressor replacement ₱8,000–18,000 (handledph.com) |
| Aircon Installation, per aircon | 1,000–6,000 | 3,000 | Davao: window ₱1,000–2,000; split ₱2,500–4,500 (1–1.5 HP) and ₱3,500–6,000 (2–2.5 HP), with brackets and standard piping (handledph.com) |

## Not changed (no reliable source)

These ranges are still the original estimates:

- **Plumbing:** pipe replacement, water heater repair, sink installation, shower installation.
- **Electrical:** lighting installation, ceiling fan installation, wiring inspection, electrical troubleshooting, panel upgrade.
- **Cleaning:** general, kitchen, bathroom, window and carpet cleaning.
- **Aircon:** basic maintenance, filter cleaning.
- **Inspection fees:** the inspection fee ranges for plumbing and electrical work. They are close to the only figure
  found, the ₱300–500 aircon diagnosis fee.

Pipe Replacement (₱650–1,500) now has a lower maximum than Leak Repair (₱400–1,700). No source covers pipe
replacement, so it was left alone until it can be checked.

## When a range changes

Prices that providers set before a range changed are kept, and residents can still book them. The provider's
Services & Prices page flags any price outside the range, and the next price change must be inside it. The update
for existing databases is migration `2026_12_19_000009_update_catalog_price_ranges.php`.

## Sources

- handld.org: [plumber, Davao](https://handld.org/ph/plumber/davao/), [plumber costs, Philippines](https://handld.org/ph/costs/plumber/), [electrician, Manila](https://handld.org/ph/electrician/manila/)
- handledph.com (Davao): [aircon cleaning](https://handledph.com/aircon-cooling/aircon-cleaning-davao/), [aircon installation](https://handledph.com/aircon-cooling/aircon-installation-davao/), [aircon repair](https://handledph.com/aircon-cooling/aircon-repair-davao/), [house cleaning prices](https://handledph.com/cleaning-services/guides/house-cleaning-prices-davao/)
- [Cebu aircon guide (liveinph.com)](https://liveinph.com/cebu-aircon-cost-sizing-monthly-guide), [ArcticAir Manila pricing](https://arcticairmanila.ph/pricing.html)
