# Elementor-pagina's (momentopname)

Een export van de Elementor-inhoud van alle pagina's op de lokale site (`nexr.local`), zodat de pagina's zoals ze nu in Elementor staan ook in Git bewaard zijn. Per pagina: titel, slug, status, template, pagina-instellingen en de Elementor-elementen.

- De pagina's worden opgebouwd door `tools/seed/seed.php`. Wijzigingen die later in Elementor zelf zijn gedaan, staan alleen in de database; deze map legt die vast.
- Links verwijzen naar `http://nexr.local/`. Bij een import op een andere omgeving vervang je die door het juiste domein (bijv. met `wp search-replace`).
- Geen persoonsgegevens: alleen publieke website-inhoud.
