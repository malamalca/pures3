<?php
    use App\Core\App;
    use App\Core\TechnicalReport;
?>
<p class="actions">
    <a class="button" href="<?= App::url('/hrup/projekti/view/' . $projectId) ?>">&larr; Nazaj</a>
</p>
<div class="porocilo">
<?php
    // Slike so imena datotek v mapi podatki; pri izvozu (CLI) neveljavna slika ustavi izvoz.
    echo TechnicalReport::render((string)$porocilo, 'Hrup', $projectId ?? null, defined('CLI'));
?>
</div>