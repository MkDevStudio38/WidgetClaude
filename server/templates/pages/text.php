<?php
/** Affiche un texte de page saisi dans l'administration : paragraphes séparés par une ligne vide, liens http(s) cliquables. */
/** @var string $text */
foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $paragraph) {
    if (trim($paragraph) === '') {
        continue;
    }
    $html = nl2br(htmlspecialchars(trim($paragraph), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $html = (string) preg_replace('#https?://[^\s<]+#', '<a href="$0" rel="noopener">$0</a>', $html);
    echo '<p>' . $html . "</p>\n";
}
