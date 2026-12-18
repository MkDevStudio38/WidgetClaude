# Widget Claude

Idée Hall : notes dans MkDevStudio38/mes-notes, dossier notes/, projet « Widget Claude »

- `server/` : relais PHP 8.2 / MySQL (socle repris d'Idée Hall). Tests : `cd server && vendor/bin/phpunit` (TEST_DB_HOST pour l'intégration).
- `android/` : application Kotlin + widget Glance. Build : `cd android && ./gradlew assembleDebug testDebugUnitTest`.
- Carte du code : `cd server && php bin/carte-du-code.php --racine=. --sortie=<mes-notes>/notes/Widget-Claude/carte-du-code.json --projet="Widget Claude" --depot=MkDevStudio38/WidgetClaude`, puis compléter les blocs Android et scripts à la main (`"origin": "manuelle"`).
