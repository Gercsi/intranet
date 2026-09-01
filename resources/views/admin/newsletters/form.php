<?php
$n=$newsletter??[];
$sampleBlocks=[['type'=>'ace_header'],['type'=>'intro','eyebrow'=>'ACE HETI ÖSSZEFOGLALÓ','heading'=>'A hét legfontosabb hírei','text'=>'<p>Röviden összegyűjtöttük a vállalat legfontosabb aktualitásait.</p>'],['type'=>'hero_news','heading'=>'KIEMELT HÍR'],['type'=>'two_column_news','heading'=>'FÓKUSZBAN'],['type'=>'divider'],['type'=>'news_list','heading'=>'TOVÁBBI HÍREK'],['type'=>'cta','label'=>'Tovább az ACE Intranetre','url'=>'#'],['type'=>'footer','text'=>'Aeroplex of Central Europe Ltd. · Aircraft Technology Center']];
$blocks=$n?json_encode(json_decode((string)$n['blocks'],true),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE):json_encode($sampleBlocks,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
$weights=$n?json_decode((string)$n['ranking_weights'],true):[];
$design=$n?json_decode((string)($n['design_settings']??'{}'),true):[];
$shown=static fn(string$key,bool$default=true):bool=>array_key_exists($key,$design)?(bool)$design[$key]:$default;
$weightFields=[
    'recency'=>['Frissesség',.35,'Az újabb híreket részesíti előnyben. Az érték az idővel fokozatosan csökken.'],
    'reads'=>['Olvasottság',.30,'Az egyedi megnyitások súlya a vegyes rangsorban.'],
    'reactions'=>['Reakciók',.20,'A hírekre adott aktív reakciók súlya.'],
    'comments'=>['Kommentek',.10,'A látható hozzászólások aktivitási súlya.'],
    'acknowledgements'=>['Tudomásulvétel',.05,'A kifejezett tudomásulvételek súlya.'],
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <a href="<?= $e($url('/admin/newsletters')) ?>">← Hírlevelek</a>
        <h1 class="h2 mt-2 mb-1"><?= $n?'Hírlevél szerkesztése':'Új hírlevél' ?></h1>
        <p class="text-secondary mb-0">Audience-safe vállalati hírlevél manuális vagy automatikus tartalommal.</p>
    </div>
    <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#newsletter-help" aria-controls="newsletter-help"><span aria-hidden="true">ⓘ</span> Beállítások magyarázata</button>
</div>

<?php if($message):?><div class="alert alert-success"><?= $e($message) ?></div><?php endif;?>

<form id="newsletter-editor-form" method="post" action="<?= $e($url('/admin/newsletters')) ?>" data-live-preview-url="<?= $e($url('/admin/newsletters/preview-live')) ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>">
    <?php if($n):?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><?php endif;?>
    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <section class="card border-0 shadow-sm mb-4"><div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-3">Alapbeállítások</h2>
                <div class="row g-3">
                    <div class="col-12 col-md-8"><label class="form-label" for="newsletter-title">Cím</label><input class="form-control" id="newsletter-title" name="title" value="<?= $e($n['title']??'') ?>" required></div>
                    <div class="col-12 col-md-4"><label class="form-label" for="newsletter-locale">Nyelv</label><select class="form-select" id="newsletter-locale" name="locale"><option value="hu" <?= ($n['locale']??'hu')==='hu'?'selected':'' ?>>HU</option><option value="en" <?= ($n['locale']??'')==='en'?'selected':'' ?>>EN</option></select></div>
                    <div class="col-12 col-md-4"><label class="form-label" for="newsletter-mode">Típus</label><select class="form-select" id="newsletter-mode" name="mode"><option value="manual" <?= ($n['mode']??'manual')==='manual'?'selected':'' ?>>Manuális</option><option value="automatic" <?= ($n['mode']??'')==='automatic'?'selected':'' ?>>Automatikus</option></select></div>
                    <div class="col-12 col-md-4"><label class="form-label" for="newsletter-digest">Digest mód</label><select class="form-select" id="newsletter-digest" name="digest_mode"><option value="uniform" <?= ($n['digest_mode']??'uniform')==='uniform'?'selected':'' ?>>Uniform / strict</option><option value="personalized" <?= ($n['digest_mode']??'')==='personalized'?'selected':'' ?>>Personalized</option></select></div>
                    <div class="col-12 col-md-4"><label class="form-label" for="newsletter-selection">Kiválasztás</label><select class="form-select" id="newsletter-selection" name="selection_strategy"><?php foreach(['manual'=>'Manuális','latest'=>'Legfrissebb','most_read'=>'Legolvasottabb','popular'=>'Legnépszerűbb','mixed'=>'Vegyes score']as$v=>$l):?><option value="<?= $v ?>" <?= ($n['selection_strategy']??'manual')===$v?'selected':'' ?>><?= $e($l) ?></option><?php endforeach;?></select></div>
                </div>
            </div></section>

            <section class="card border-0 shadow-sm mb-4"><div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-1">Automatikus kiválasztás és ranking</h2><p class="small text-secondary mb-3">A súlyok 0 és 1 között adhatók meg, és csak a „Vegyes score” stratégiánál érvényesülnek.</p>
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-lg-4"><label class="form-label fw-semibold" for="newsletter-top-n">Top N hírek</label><input class="form-control" id="newsletter-top-n" type="number" min="1" max="50" name="top_n" value="<?= (int)($n['top_n']??5) ?>"><div class="form-text">Legfeljebb ennyi hír kerül a levélbe.</div></div>
                    <?php foreach($weightFields as$key=>[$label,$default,$description]):?><div class="col-12 col-sm-6 col-lg-4"><label class="form-label fw-semibold" for="weight-<?= $e($key) ?>"><?= $e($label) ?></label><div class="input-group"><input class="form-control" id="weight-<?= $e($key) ?>" type="number" step="0.05" min="0" max="1" inputmode="decimal" name="weight_<?= $e($key) ?>" value="<?= $e($weights[$key]??$default) ?>"><span class="input-group-text">0–1</span></div><div class="form-text"><?= $e($description) ?></div></div><?php endforeach;?>
                </div>
            </div></section>

        </div>

        <div class="col-12 col-xl-4"><section class="card border-0 shadow-sm"><div class="card-body p-3 p-md-4">
            <h2 class="h5">Audience és állapot</h2>
            <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_company_wide" value="1" <?= !empty($n['is_company_wide'])?'checked':'' ?>><span class="form-check-label">Teljes vállalat</span></label>
            <label class="form-label" for="newsletter-owner">Owner szervezeti egység</label><select class="form-select mb-3" id="newsletter-owner" name="owner_organizational_unit_id"><option value="">—</option><?php foreach($options['organizationalUnits']as$o):?><option value="<?= (int)$o['id'] ?>" <?= (int)($n['owner_organizational_unit_id']??0)===(int)$o['id']?'selected':'' ?>><?= $e($o['path']?:$o['name']) ?></option><?php endforeach;?></select>
            <label class="form-label" for="newsletter-orgs">Szervezeti egységek</label><select class="form-select mb-2" id="newsletter-orgs" multiple name="organizational_unit_ids[]"><?php foreach($options['organizationalUnits']as$o):?><option value="<?= (int)$o['id'] ?>" <?= in_array((int)$o['id'],$targets['organizational_units'],true)?'selected':'' ?>><?= $e($o['path']?:$o['name']) ?></option><?php endforeach;?></select>
            <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="include_descendants" value="1" <?= !empty($n['include_descendants'])?'checked':'' ?>><span class="form-check-label">Leszármazott egységekkel együtt</span></label>
            <?php foreach(['groups'=>'Csoportok','roles'=>'Szerepkörök','users'=>'Felhasználók']as$k=>$label):?><label class="form-label" for="newsletter-<?= $e($k) ?>"><?= $e($label) ?></label><select class="form-select mb-3" id="newsletter-<?= $e($k) ?>" multiple name="<?= substr($k,0,-1) ?>_ids[]"><?php foreach($options[$k]as$o):?><option value="<?= (int)$o['id'] ?>" <?= in_array((int)$o['id'],$targets[$k],true)?'selected':'' ?>><?= $e($o['name']??$o['display_name']) ?></option><?php endforeach;?></select><?php endforeach;?>
            <label class="form-label" for="newsletter-status">Státusz</label><select class="form-select" id="newsletter-status" name="status"><?php foreach(['draft','active','inactive','archived']as$s):?><option value="<?= $s ?>" <?= ($n['status']??'draft')===$s?'selected':'' ?>><?= $e($s) ?></option><?php endforeach;?></select>
        </div></section><button class="btn btn-primary w-100 mt-3" type="submit">Hírlevél mentése</button></div>
    </div>

    <div class="row g-4 mt-1 newsletter-live-workspace">
        <div class="col-12 col-xl-6">
            <section class="card border-0 shadow-sm mb-4"><div class="card-body p-3 p-md-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><h2 class="h5 mb-0">Tartalmi blokkok</h2><button class="btn btn-sm btn-outline-primary" type="button" id="load-ace-newsletter-sample">ACE minta betöltése</button></div><label class="form-label" for="newsletter-blocks">Blokk editor (JSON)</label><textarea class="form-control font-monospace" id="newsletter-blocks" name="blocks_json" rows="20" required><?= $e($blocks) ?></textarea><div class="form-text">A minta: ACE fejléc, bevezető, hero hír, kétoszlopos fókusz, hírlista, CTA és footer. A jobb oldali előnézet gépelés közben automatikusan frissül.</div></div></section>

            <section class="card border-0 shadow-sm"><div class="card-body p-3 p-md-4"><h2 class="h5 mb-3">Megjelenés és manuális tartalom</h2><div class="row g-3">
                <div class="col-12 col-md-4"><label class="form-label" for="newsletter-width">Tartalomszélesség</label><div class="input-group"><input class="form-control" id="newsletter-width" type="number" min="480" max="700" name="content_width" value="<?= (int)($design['content_width']??640) ?>"><span class="input-group-text">px</span></div></div>
                <div class="col-12 col-md-8"><span class="form-label d-block">Megjelenő metaadatok</span><div class="d-flex flex-column flex-sm-row flex-wrap gap-2 gap-sm-4 pt-sm-2"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_category" value="1" <?= $shown('show_category')?'checked':'' ?>><span class="form-check-label">Kategória</span></label><label class="form-check"><input class="form-check-input" type="checkbox" name="show_date" value="1" <?= $shown('show_date')?'checked':'' ?>><span class="form-check-label">Dátum</span></label><label class="form-check"><input class="form-check-input" type="checkbox" name="show_excerpt" value="1" <?= $shown('show_excerpt')?'checked':'' ?>><span class="form-check-label">Összefoglaló</span></label></div></div>
                <div class="col-12"><label class="form-label" for="newsletter-news">Manuális hírek</label><select class="form-select" id="newsletter-news" multiple size="10" name="news_ids[]"><?php foreach($newsItems as$item):?><option value="<?= (int)$item['id'] ?>" <?= in_array((int)$item['id'],$selectedNews,true)?'selected':'' ?>><?= $e($item['title'].' · '.strtoupper($item['locale'])) ?></option><?php endforeach;?></select><div class="form-text">A manuális stratégiánál a kijelölés sorrendje számít; csak a címzett számára látható, nem lejárt hírek kerülnek ki.</div></div>
            </div></div></section>
        </div>

        <div class="col-12 col-xl-6">
            <section class="card border-0 shadow-sm newsletter-live-preview-card"><div class="card-body p-3 p-md-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><div><h2 class="h5 mb-1">Live hírlevél-előnézet</h2><p class="small text-secondary mb-0">A bejelentkezett felhasználó számára látható tartalommal.</p></div><span class="badge text-bg-secondary" id="newsletter-live-preview-status" aria-live="polite">Frissítés…</span></div><iframe class="newsletter-live-preview-frame" id="newsletter-live-preview-frame" name="newsletter-live-preview-frame" title="Live hírlevél-előnézet" sandbox="" referrerpolicy="no-referrer"></iframe></div></section>
        </div>
    </div>
</form>

<?php if($n):?>
<div class="row g-4 mt-2">
    <div class="col-12 col-lg-7"><section class="card h-100"><div class="card-body p-3 p-md-4"><h2 class="h5">Tesztküldés és HTML-előnézet</h2><p class="text-secondary small">Mindkettő a bejelentkezett felhasználó számára látható hírekkel készül, akkor is, ha ő nincs a newsletter audience-ben.</p><div class="d-grid d-sm-flex flex-wrap gap-2 mb-4"><a class="btn btn-outline-primary" target="_blank" rel="noopener" href="<?= $e($url('/admin/newsletters/'.$n['id'].'/preview?viewport=desktop')) ?>">Előnézet – monitor ↗</a><a class="btn btn-outline-primary" target="_blank" rel="noopener" href="<?= $e($url('/admin/newsletters/'.$n['id'].'/preview?viewport=mobile')) ?>">Előnézet – mobil ↗</a></div>
        <?php if($canAny('newsletter.send')):?><form method="post" action="<?= $e($url('/admin/newsletters/'.$n['id'].'/force-test')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="btn btn-warning" type="submit">Kényszerített tesztküldés saját címemre</button><div class="form-text">Az Ön profiljában szereplő e-mail címre, a központi kézbesítési queue-n keresztül.</div></form><hr>
        <form method="post" action="<?= $e($url('/admin/newsletters/'.$n['id'].'/send')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><label class="form-label" for="newsletter-test-user">Audience-alapú próbaküldés / manuális küldés</label><select class="form-select mb-2" id="newsletter-test-user" name="test_user_id"><option value="0">Teljes audience manuális küldése</option><?php foreach($options['users']as$u):?><option value="<?= (int)$u['id'] ?>"><?= $e($u['display_name']) ?></option><?php endforeach;?></select><button class="btn btn-outline-secondary" type="submit">Küldés queue-ba</button></form><?php else:?><div class="alert alert-secondary mb-0">Teszt- vagy manuális küldéshez <code>newsletter.send</code> jogosultság szükséges.</div><?php endif;?>
        <form class="mt-3" method="post" action="<?= $e($url('/admin/newsletters/'.$n['id'].'/duplicate')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><button class="btn btn-outline-secondary" type="submit">Másolat készítése</button></form>
    </div></section></div>
    <div class="col-12 col-lg-5"><section class="card h-100"><div class="card-body p-3 p-md-4"><h2 class="h5">Automatikus schedule</h2><form method="post" action="<?= $e($url('/admin/newsletters/'.$n['id'].'/schedule')) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrfToken()) ?>"><div class="row g-3"><div class="col-12 col-sm-6"><label class="form-label">Gyakoriság</label><select class="form-select" name="frequency"><option value="weekly">Heti</option><option value="monthly">Havi</option></select></div><div class="col-6 col-sm-3"><label class="form-label">Hét napja</label><input class="form-control" type="number" min="1" max="7" name="weekday" value="1"></div><div class="col-6 col-sm-3"><label class="form-label">Hó napja</label><input class="form-control" type="number" min="1" max="28" name="month_day" value="1"></div><div class="col-12 col-sm-6"><label class="form-label">Idő</label><input class="form-control" type="time" name="send_time" value="08:00"></div><div class="col-12 col-sm-6"><label class="form-label">Időzóna</label><input class="form-control" name="timezone" value="Europe/Budapest"></div></div><button class="btn btn-outline-primary mt-3" type="submit">Schedule hozzáadása</button></form></div></section></div>
</div>
<section class="card mt-4"><div class="card-body p-3 p-md-4"><h2 class="h5">Kiküldési audit</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Run</th><th>Típus</th><th>Címzettek</th><th>Variánsok</th><th>Queued</th><th>Failed/skipped</th><th></th></tr></thead><tbody><?php foreach($runs as$r):?><tr><td><?= (int)$r['id'] ?></td><td><?= $e($r['trigger_type']) ?></td><td><?= (int)$r['recipient_count'] ?></td><td><?= (int)$r['variant_count'] ?></td><td><?= (int)$r['queued_count'] ?></td><td><?= (int)$r['failed_count'] ?>/<?= (int)$r['skipped_count'] ?></td><td><a href="<?= $e($url('/admin/newsletters/'.$n['id'].'/runs/'.$r['id'])) ?>">Részletek</a></td></tr><?php endforeach;?></tbody></table></div></div></section>
<?php else:?><div class="alert alert-info mt-4">A HTML-előnézet és a saját címre küldött tesztlevél mentés után válik elérhetővé.</div><?php endif;?>

<div class="modal fade" id="newsletter-help" tabindex="-1" aria-labelledby="newsletter-help-title" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="newsletter-help-title">Hírlevél-beállítások részletes magyarázata</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Bezárás"></button></div><div class="modal-body"><div class="row g-4">
    <div class="col-12 col-lg-6"><h3 class="h6">Típus és kiválasztás</h3><dl><dt>Manuális</dt><dd>A szerkesztő választja ki és rendezi a híreket.</dd><dt>Automatikus</dt><dd>A rendszer a kiválasztási stratégia és a Top N alapján válogat.</dd><dt>Legfrissebb</dt><dd>Publikálási idő szerint a legújabb látható hírek.</dd><dt>Legolvasottabb</dt><dd>Az egyedi olvasások száma alapján rendez.</dd><dt>Legnépszerűbb</dt><dd>Olvasások, reakciók és kommentek egyszerű aktivitási sorrendje.</dd><dt>Vegyes score</dt><dd>A megadott öt ranking súly kombinációját használja.</dd></dl></div>
    <div class="col-12 col-lg-6"><h3 class="h6">Digest mód és biztonság</h3><dl><dt>Uniform / strict</dt><dd>Minden címzett ugyanazt kapja; csak minden címzett számára látható hírt enged be.</dd><dt>Personalized</dt><dd>A tartalom címzettenként eltérhet, de kizárólag az adott felhasználó számára látható hírekből.</dd><dt>Top N</dt><dd>A bekerülő hírek maximális száma 1–50 között.</dd><dt>Nyelv</dt><dd>Az automatikus válogatás csak a választott nyelv híreit veszi figyelembe.</dd></dl></div>
    <div class="col-12"><h3 class="h6">Ranking súlyok</h3><p>A súlyok 0–1 közötti értékek. A nagyobb érték erősebben befolyásolja a vegyes rangsort. Nem szükséges pontosan 1-re összeadódniuk. Frissesség: <code>1 / (1 + eltelt napok)</code>; a többi mutató logaritmikusan skálázott.</p></div>
    <div class="col-12 col-lg-6"><h3 class="h6">Audience</h3><p>A célzások OR kapcsolatban vannak: teljes vállalat, szervezeti egység és leszármazottai, csoport, szerepkör vagy konkrét user. Az owner szervezeti egység az adminisztrációs permission scope, nem maga a címzetti kör.</p></div>
    <div class="col-12 col-lg-6"><h3 class="h6">Állapot és schedule</h3><dl><dt>Draft</dt><dd>Szerkeszthető, automatikusan nem fut.</dd><dt>Active</dt><dd>Az aktív schedule-ok feldolgozhatják.</dd><dt>Inactive</dt><dd>Ideiglenesen kikapcsolt.</dd><dt>Archived</dt><dd>Lezárt, történeti elem.</dd><dt>Heti/havi schedule</dt><dd>A helyi időzónából UTC időpont készül; több schedule is létrehozható.</dd></dl></div>
    <div class="col-12"><h3 class="h6">Blokkok és megjelenés</h3><p>A JSON editor allowlistelt blokkokat fogad. Az <code>intro</code> bevezetőt, a <code>hero_news</code> kiemelt hírt, a <code>news_list</code> listát, a <code>cta</code> gombot, az <code>events</code> eseményeket, a <code>survey</code> kérdőívet jelöl. A tartalomszélesség 480–700 px lehet.</p></div>
    <div class="col-12"><h3 class="h6">Teszt és előnézet</h3><p>A monitor- és mobil-előnézet új lapon nyílik meg. A kényszerített tesztküldés kizárólag a bejelentkezett felhasználó profilcímére küld, az audience-tagságot nem kéri, de a News visibilityt nem kerüli meg. A kézbesítést a központi worker végzi.</p></div>
</div></div><div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Értem</button></div></div></div></div>
<textarea id="ace-newsletter-sample-data" hidden aria-hidden="true"><?= $e(json_encode($sampleBlocks,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?></textarea>
