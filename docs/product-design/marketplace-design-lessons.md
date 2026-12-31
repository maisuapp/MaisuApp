# MaisuApp — Marketplace Design Lessons from the Historical Archive

**Source basis:** local GetNinjas case-study PDF (2020), MaisuApp project brief (2023), and archived MaisuApp terms and provider-flow material.  
**Status:** design lessons and legal-risk flags; not legal advice.

## 1. What the GetNinjas case study warned about

The archive includes the academic paper “Ninjas fazem bico? Um estudo de plataforma de crowdsourcing no Brasil” (Journal of Institutional Studies, 2020). It describes interviews with 24 providers registered on GetNinjas.

The paper's abstract identifies three concerns:
- Strong competition among providers, described as a kind of negative auction.
- One-sided public customer ratings, without a meaningful opportunity for the provider to respond before the rating is published.
- Charging providers virtual coins to access work proposals. The authors argued that this arrangement raised legal concerns under the Brazilian legal framework they analyzed, including ILO Convention 181 and Brazilian Law 6.019/1974.

**Important limitation:** this is a Brazil-focused academic analysis from 2020. It does not establish the legal position in Japan. Its value for MaisuApp is as a product-design warning and a reason to obtain Japan-specific legal review before choosing a lead-fee model.

## 2. Design principles for MaisuApp

### Avoid pay-to-race lead access

Do not create a system in which providers must pay quickly just to see a customer's contact details, with the first few payers taking the opportunity. That can create:
- Provider frustration when leads are duplicated, unreachable, vague, or already taken.
- Incentives to buy more credits rather than improve service quality.
- Price undercutting and poor customer outcomes.
- Distrust among providers who cannot see how lead allocation works.

A safer experiment is to qualify the request first, show the provider enough scope to assess fit, and charge only for a clearly defined qualified opportunity or completed value. Test provider willingness to pay before selecting a pricing model.

### Do not turn service matching into a race to the lowest price

A marketplace should help customers compare scope, reliability, timing, language, credentials, and price. It should not force providers into an opaque bidding race where the lowest quote wins regardless of quality.

### Build fair reputation mechanisms

- Give customers a structured way to rate the completed service.
- Give providers a right of reply and a dispute/appeal path.
- Separate verified facts from user opinions.
- Publish what each trust badge actually means.
- Do not present a scraped profile, email claim, or unreviewed profile as identity-verified.

### Keep the customer request quality high

Before a provider receives a lead, MaisuApp should clarify:
- What work is needed and what is out of scope.
- Where and when it is needed.
- Photos or documents only when necessary and with consent.
- Budget range, if the customer is comfortable sharing it.
- Language requirements and any access constraints.

A well-qualified request is more valuable than a large volume of vague leads.

## 3. Legal and operational boundary

MaisuApp's archived 2023 model described direct contact and negotiation between customers and providers, with MaisuApp acting as a platform rather than the service provider. That contractual description alone does not determine the legal classification of the real operation.

Before launch in Japan, obtain qualified local advice on:
- Whether the planned activity is a general service marketplace, paid employment placement, worker dispatch, or another regulated intermediary activity.
- Whether provider-paid lead fees or success fees trigger specific restrictions.
- Consumer protection, cancellation, refunds, platform liability, and dispute handling.
- Privacy, consent, data sharing, and retention under Japan's APPI and related rules.
- Sector-specific qualifications, insurance, permits, and safety obligations.

Keep employment placement separate from general service-provider matching. Do not use the platform to arrange jobs or introduce workers to employers unless the required Japanese licensing and operating model are confirmed.

## 4. Recommended monetization experiments

Do not commit to a credit wallet because it existed in the historical business plan.

Test in this order:
1. Free onboarding and free initial requests while the marketplace is manually operated.
2. A transparent fee for a verified, qualified lead, with clear refund rules for invalid leads.
3. A success fee or commission only if the legal and payment model is confirmed and both sides understand the terms.
4. A provider subscription only after recurring demand and measurable lead value exist.

Track provider-level economics: leads received, valid leads, contact rate, quote rate, completed jobs, revenue, refunds, and provider retention.

## 5. Product decision

The strongest lesson from the archive is not “copy GetNinjas.” It is the opposite: preserve the useful request-to-provider workflow, but design for trust, fair lead distribution, clear scope, bilateral reputation, and transparent economics from the beginning.
