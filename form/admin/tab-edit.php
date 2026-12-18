<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$g = db_row('SELECT * FROM tab_groups WHERE id = ?', [(int) get('id')]);
if (!$g) {
    flash('error', 'Tab group not found.');
    redirect('admin/tabs.php');
}
$forms = db_all('SELECT * FROM forms ORDER BY title');
$formIds = array_map('intval', array_column($forms, 'id'));

if (is_post()) {
    csrf_check();
    $tabs = [];
    foreach ((array) ($_POST['tabs'] ?? []) as $t) {
        $title = trim((string) ($t['title'] ?? ''));
        $fid = (int) ($t['form_id'] ?? 0);
        if ($title === '' && !$fid) {
            continue; // empty row
        }
        $tabs[] = ['title' => mb_substr($title !== '' ? $title : 'Tab', 0, 60), 'form_id' => in_array($fid, $formIds, true) ? $fid : 0];
    }
    $s = tab_group_settings($g);
    foreach (tab_group_settings_defaults() as $k => $def) {
        if (isset($_POST['s'][$k])) {
            $s[$k] = mb_substr(trim((string) $_POST['s'][$k]), 0, 120);
        }
    }
    $s['card'] = !empty($_POST['s']['card']) ? '1' : '0';
    $s['default_tab'] = (string) max(1, min(max(1, count($tabs)), (int) $s['default_tab']));
    $name = post('name') ?: $g['name'];
    db_exec('UPDATE tab_groups SET name = ?, slug = ?, tabs = ?, settings = ? WHERE id = ?', [
        mb_substr($name, 0, 190), tab_unique_slug(post('slug') ?: $name, $g['id']), json_encode($tabs, JSON_UNESCAPED_UNICODE), json_encode($s, JSON_UNESCAPED_UNICODE), (int) $g['id'],
    ]);
    flash('success', 'Tabs saved.');
    redirect('admin/tab-edit.php?id=' . $g['id']);
}

$pageTitle = 'Tabs: ' . $g['name'];
$activeNav = 'tabs';
$s = tab_group_settings($g);
$tabs = tab_group_tabs($g) ?: [['title' => '', 'form_id' => 0]];
$formMap = [];
foreach ($forms as $f) {
    $formMap[(int) $f['id']] = ['title' => $f['title'], 'status' => $f['status'], 'embed' => form_embed_direct_url($f), 'edit' => url('admin/form-builder.php?id=' . $f['id'])];
}
$groupUrl = tab_group_url($g);
$groupEmbed = tab_group_url($g, true);
require __DIR__ . '/_header.php';

function tab_color($name, $label, $val)
{
    return '<div class="col-sm-6 col-lg-3"><label class="form-label small">' . e($label) . '</label><div class="input-group input-group-sm"><input type="color" class="form-control form-control-color" value="' . e($val) . '" oninput="this.nextElementSibling.value=this.value"><input class="form-control" name="s[' . e($name) . ']" value="' . e($val) . '" oninput="if(/^#[0-9a-f]{6}$/i.test(this.value))this.previousElementSibling.value=this.value"></div></div>';
}
function tab_num($name, $label, $val, $min = 0, $max = 200)
{
    return '<div class="col-sm-6 col-lg-3"><label class="form-label small">' . e($label) . '</label><input class="form-control form-control-sm" type="number" min="' . $min . '" max="' . $max . '" name="s[' . e($name) . ']" value="' . e($val) . '"></div>';
}
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <a class="btn btn-sm btn-light" href="<?= e(url('admin/tabs.php')) ?>"><i class="bi bi-arrow-left me-1"></i>All tab groups</a>
  <a class="btn btn-sm btn-light" href="<?= e($groupUrl) ?>" target="_blank"><i class="bi bi-eye me-1"></i>Open page</a>
</div>
<form method="post" id="tabsForm">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-xl-7">
      <div class="card card-soft mb-3">
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Group name <span class="text-muted small">(admin only)</span></label><input class="form-control" name="name" value="<?= e($g['name']) ?>" required></div>
            <div class="col-md-6"><label class="form-label">URL slug</label><div class="input-group"><span class="input-group-text small">/t/</span><input class="form-control" name="slug" value="<?= e($g['slug']) ?>"></div></div>
          </div>
        </div>
      </div>

      <div class="card card-soft mb-3">
        <div class="card-header bg-transparent d-flex align-items-center"><span class="fw-semibold"><i class="bi bi-segmented-nav me-1"></i>Tabs</span>
          <button type="button" class="btn btn-sm btn-primary ms-auto" id="addTab"><i class="bi bi-plus-lg me-1"></i>Add Tab</button></div>
        <div class="card-body" id="tabRows">
          <?php foreach ($tabs as $i => $t): ?>
          <div class="tab-row card card-soft mb-2"><div class="card-body p-3">
            <div class="row g-2 align-items-end">
              <div class="col-md-4"><label class="form-label small mb-1">Tab title</label><input class="form-control form-control-sm" data-n="title" value="<?= e($t['title']) ?>" placeholder="e.g. Donation"></div>
              <div class="col-md-6"><label class="form-label small mb-1">Form shown in this tab</label>
                <select class="form-select form-select-sm tab-form" data-n="form_id"><option value="">&mdash; choose a form &mdash;</option>
                  <?php foreach ($forms as $f): ?><option value="<?= (int) $f['id'] ?>"<?= (int) $t['form_id'] === (int) $f['id'] ? ' selected' : '' ?>><?= e($f['title']) ?><?= $f['status'] !== 'active' ? ' (inactive)' : '' ?></option><?php endforeach; ?>
                </select></div>
              <div class="col-md-2 text-end text-nowrap">
                <button type="button" class="btn btn-sm btn-light tab-up" title="Move up"><i class="bi bi-arrow-up"></i></button>
                <button type="button" class="btn btn-sm btn-light tab-down" title="Move down"><i class="bi bi-arrow-down"></i></button>
                <button type="button" class="btn btn-sm btn-light text-danger tab-del" title="Remove tab"><i class="bi bi-trash"></i></button>
              </div>
              <div class="col-12 tab-code-wrap">
                <label class="form-label small mb-1 d-flex align-items-center">This tab's iframe code <span class="tab-warn text-warning ms-2 small"></span>
                  <a class="ms-auto small tab-edit-link" href="#" target="_blank">Edit form</a></label>
                <div class="input-group input-group-sm"><textarea class="form-control font-monospace small tab-code" rows="2" readonly></textarea><button type="button" class="btn btn-outline-primary tab-copy" title="Copy"><i class="bi bi-clipboard"></i></button></div>
              </div>
            </div>
          </div></div>
          <?php endforeach; ?>
        </div>
        <div class="card-footer bg-transparent small text-muted">Tabs appear in this order. The first tab (or the one set as default below) opens first. Each tab loads its form only when it's opened.</div>
      </div>

      <div class="card card-soft mb-3">
        <div class="card-header bg-transparent fw-semibold"><i class="bi bi-palette me-1"></i>Toggle style</div>
        <div class="card-body"><div class="row g-3">
          <?= tab_color('bar_bg', 'Bar background', $s['bar_bg']) ?>
          <?= tab_color('active_bg', 'Selected tab background', $s['active_bg']) ?>
          <?= tab_color('active_text', 'Selected tab text', $s['active_text']) ?>
          <?= tab_color('text', 'Other tabs text', $s['text']) ?>
          <?= tab_num('font_size', 'Font size (px)', $s['font_size'], 10, 40) ?>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Font weight</label><select class="form-select form-select-sm" name="s[font_weight]"><?php foreach (['400' => 'Normal', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold'] as $k => $v): ?><option value="<?= $k ?>"<?= (string) $s['font_weight'] === (string) $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
          <?= tab_num('tab_height', 'Tab height (px)', $s['tab_height'], 30, 120) ?>
          <?= tab_num('bar_radius', 'Bar corner radius (px)', $s['bar_radius'], 0, 60) ?>
          <?= tab_num('bar_padding', 'Bar inner padding (px)', $s['bar_padding'], 0, 30) ?>
          <?= tab_num('gap_below', 'Space below the bar (px)', $s['gap_below'], 0, 120) ?>
          <?= tab_num('max_width', 'Max width (px, 0 = full width)', $s['max_width'], 0, 3000) ?>
          <div class="col-sm-6 col-lg-3"><label class="form-label small">Open first</label><select class="form-select form-select-sm" name="s[default_tab]" id="defaultTab"></select></div>
          <div class="col-12"><hr class="my-1"></div>
          <div class="col-sm-6 col-lg-3 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="s[card]" value="1" id="tCard"<?= $s['card'] === '1' ? ' checked' : '' ?>><label class="form-check-label small" for="tCard">Card with border around tabs &amp; form</label></div></div>
          <?= tab_color('card_bg', 'Card background', $s['card_bg']) ?>
          <?= tab_color('card_border', 'Card border', $s['card_border']) ?>
          <?= tab_num('card_radius', 'Card radius (px)', $s['card_radius'], 0, 60) ?>
          <?= tab_num('card_padding', 'Card padding (px)', $s['card_padding'], 0, 80) ?>
          <?= tab_color('page_bg', 'Page background (full page)', $s['page_bg']) ?>
          <?= tab_num('iframe_height', 'Starting form height (px)', $s['iframe_height'], 200, 5000) ?>
        </div></div>
      </div>
      <div class="d-flex justify-content-end mb-3"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Save tabs</button></div>
    </div>

    <div class="col-xl-5">
      <div class="card card-soft mb-3">
        <div class="card-header bg-transparent fw-semibold"><i class="bi bi-wordpress me-1"></i>Put all tabs on your website</div>
        <div class="card-body">
          <label class="form-label small mb-1">Direct link</label>
          <div class="input-group input-group-sm mb-3"><input class="form-control" readonly value="<?= e($groupUrl) ?>"><button type="button" class="btn btn-outline-primary" data-copy="<?= e($groupUrl) ?>"><i class="bi bi-clipboard"></i></button></div>
          <label class="form-label small mb-1">iframe code (WordPress Custom HTML block)</label>
          <textarea class="form-control font-monospace small mb-2" rows="6" readonly id="groupCode"><?= e('<iframe src="' . $groupEmbed . '" title="' . $g['name'] . '" width="100%" height="' . (int) $s['iframe_height'] . '" frameborder="0" scrolling="no" style="border:0;width:100%;max-width:100%;display:block;"></iframe>' . "\n" . '<script src="' . url('embed.js') . '"></script>') ?></textarea>
          <button type="button" class="btn btn-sm btn-primary" data-copy-target="#groupCode"><i class="bi bi-clipboard me-1"></i>Copy iframe code</button>
          <div class="form-text mt-2">The script makes the iframe grow automatically with the form inside each tab. Or use the one-line version: <code><?= e('<script src="' . url('embed.js') . '" data-tabs="' . $g['slug'] . '"></script>') ?></code></div>
        </div>
      </div>
      <div class="card card-soft">
        <div class="card-header bg-transparent d-flex align-items-center fw-semibold"><i class="bi bi-display me-1"></i>Preview <span class="small text-muted fw-normal ms-2">(saved version)</span>
          <button type="button" class="btn btn-sm btn-light ms-auto" id="reloadPreview"><i class="bi bi-arrow-clockwise"></i></button></div>
        <div class="card-body p-2" style="background:#f5f7f9"><iframe id="tabPreview" src="<?= e($groupEmbed) ?>" style="width:100%;height:700px;border:0;background:#fff;border-radius:10px"></iframe></div>
      </div>
    </div>
  </div>
</form>
<?php
$extraFoot = '<script>
$(function(){
  var FORMS = ' . json_encode($formMap, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ', DEF = ' . (int) $s['default_tab'] . ', H = ' . (int) $s['iframe_height'] . ';
  function esc(s){ return String(s).replace(/&/g,"&amp;").replace(/"/g,"&quot;").replace(/</g,"&lt;"); }
  function refresh(){
    var $rows = $("#tabRows .tab-row"), opts = "";
    $rows.each(function(i){
      $(this).find("[data-n]").each(function(){ this.name = "tabs[" + i + "][" + $(this).data("n") + "]"; });
      var f = FORMS[$(this).find(".tab-form").val()], title = $(this).find("[data-n=title]").val() || ("Tab " + (i + 1));
      $(this).find(".tab-code-wrap").toggle(!!f);
      if (f) {
        $(this).find(".tab-code").val("<iframe src=\"" + f.embed + "\" title=\"" + esc(title) + "\" width=\"100%\" height=\"" + H + "\" frameborder=\"0\" scrolling=\"no\" style=\"border:0;width:100%;max-width:100%;display:block;\"></iframe>");
        $(this).find(".tab-edit-link").attr("href", f.edit);
        $(this).find(".tab-warn").text(f.status !== "active" ? "This form is inactive - visitors will see \"not available\". Activate it in its Settings." : "");
      }
      opts += "<option value=\"" + (i + 1) + "\"" + ((i + 1) === DEF ? " selected" : "") + ">" + esc(title) + "</option>";
    });
    var cur = $("#defaultTab").val(); $("#defaultTab").html(opts); if (cur) { $("#defaultTab").val(cur); if (!$("#defaultTab").val()) $("#defaultTab").val("1"); }
    $rows.find(".tab-del").prop("disabled", $rows.length <= 1);
  }
  $("#addTab").on("click", function(){
    var $c = $("#tabRows .tab-row").first().clone();
    $c.find("input").val(""); $c.find("select").val(""); $c.find(".tab-code").val("");
    $("#tabRows").append($c); refresh(); $c.find("[data-n=title]").trigger("focus");
  });
  $("#tabRows").on("click", ".tab-del", function(){ if ($("#tabRows .tab-row").length > 1) { $(this).closest(".tab-row").remove(); refresh(); } });
  $("#tabRows").on("click", ".tab-up", function(){ var $r = $(this).closest(".tab-row"); $r.prev(".tab-row").before($r); refresh(); });
  $("#tabRows").on("click", ".tab-down", function(){ var $r = $(this).closest(".tab-row"); $r.next(".tab-row").after($r); refresh(); });
  $("#tabRows").on("input change", "[data-n]", function(){
    var $r = $(this).closest(".tab-row");
    if ($(this).is(".tab-form") && !$r.find("[data-n=title]").val() && FORMS[this.value]) { $r.find("[data-n=title]").val(FORMS[this.value].title.replace(/\s+Form$/i, "")); }
    refresh();
  });
  $("#tabRows").on("click", ".tab-copy", function(){ FB.copy($(this).siblings(".tab-code").val()); });
  $("#reloadPreview").on("click", function(){ var f = document.getElementById("tabPreview"); f.src = f.src; });
  window.addEventListener("message", function(e){ var f = document.getElementById("tabPreview"); if (e.source === f.contentWindow && e.data && e.data.fbFormHeight) { f.style.height = Math.min(1400, e.data.fbFormHeight + 10) + "px"; } });
  refresh();
});
</script>';
require __DIR__ . '/_footer.php';
