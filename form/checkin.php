<?php
/**
 * Volunteer ticket verification & attendance page.
 *   checkin.php?p={slug}
 * 1. Volunteer enters the access code (set by the admin) and their name.
 * 2. Search by ticket number, phone, first name or last name.
 * 3. See whether the person is registered, their payment status, and mark them as attended.
 */
require __DIR__ . '/includes/bootstrap.php';
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
start_session();

$page = checkin_page_by_slug(get('p') ?: post('p'));
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

if (!$page || (int) $page['enabled'] !== 1 || $page['code_hash'] === '') {
    http_response_code(404);
    if ($ajax) {
        json_out(['ok' => false, 'message' => 'This page is not available.'], 404);
    }
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Not available</title></head>'
        . '<body style="font-family:Arial,sans-serif;padding:40px 20px;text-align:center;color:#333"><h2>This page is not available</h2><p>Please contact the event organizer.</p></body></html>');
}

$skey = 'checkin_' . (int) $page['id'];
$sig = substr(hash('sha256', $page['code_hash']), 0, 16);   // changing the code logs everybody out
$auth = $_SESSION[$skey] ?? null;
if ($auth && (($auth['sig'] ?? '') !== $sig || time() - (int) ($auth['time'] ?? 0) > 43200)) {
    $auth = null;
    unset($_SESSION[$skey]);
}
$error = '';

if (is_post()) {
    csrf_check($ajax);
    $action = post('action');
    if ($action === 'login') {
        $rk = 'p' . $page['id'];
        if (rate_hits('checkin_code', 15, $rk) >= 8) {
            $error = 'Too many wrong codes. Please wait 15 minutes and try again.';
        } elseif (post('volunteer') === '') {
            $error = 'Please enter your name.';
        } elseif (!password_verify((string) ($_POST['code'] ?? ''), $page['code_hash'])) {
            rate_hit('checkin_code', $rk);
            $error = 'The access code is not correct.';
        } else {
            rate_clear('checkin_code', $rk);
            session_regenerate_id(true);
            $_SESSION[$skey] = ['sig' => $sig, 'name' => mb_substr(post('volunteer'), 0, 120), 'time' => time()];
            redirect(checkin_url($page));
        }
    } elseif ($action === 'logout') {
        unset($_SESSION[$skey]);
        redirect(checkin_url($page));
    } elseif (!$auth) {
        json_out(['ok' => false, 'message' => 'Your session has ended. Please enter the access code again.', 'relogin' => true], 401);
    } elseif ($action === 'search') {
        $by = in_array(post('by'), ['ticket', 'phone', 'first_name', 'last_name'], true) ? post('by') : 'ticket';
        json_out(['ok' => true, 'results' => checkin_search($page, $by, post('q'))]);
    } elseif ($action === 'mark') {
        list($st, $msg, $row) = checkin_mark($page, post('type') === 'child' ? 'child' : 'parent', (int) post('id'), $auth['name']);
        json_out(['ok' => $st !== 'error', 'status' => $st, 'message' => $msg,
            'attended_at' => $row ? fmt_date($row['attended_at']) : '', 'attended_by' => $row['attended_by'] ?? '']);
    }
}
$title = $page['name'];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?></title>
<style>
:root{--navy:#011E5B;--navy2:#00143f;--line:#e3e6eb;--muted:#667085;--ok:#15803d;--okbg:#dcfce7;--warn:#b45309;--warnbg:#fef3c7;--bad:#b91c1c;--badbg:#fee2e2}
*{box-sizing:border-box}body{margin:0;font-family:Helvetica,Arial,sans-serif;background:#f4f6f9;color:#1a1a1a;font-size:16px}
.wrap{max-width:720px;margin:0 auto;padding:18px 14px 40px}
.top{display:flex;align-items:center;gap:10px;margin-bottom:14px}.top h1{font-size:20px;margin:0;color:var(--navy);flex:1}
.who{font-size:13px;color:var(--muted)}.who button{background:none;border:0;color:var(--navy);text-decoration:underline;cursor:pointer;font-size:13px;padding:0 0 0 6px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px}
label{display:block;font-weight:600;font-size:14px;margin:12px 0 6px}
input[type=text],input[type=password],input[type=search]{width:100%;font:inherit;padding:13px 16px;border:1px solid #d5d5d5;border-radius:12px;outline:none;min-height:50px}
input:focus{border-color:var(--navy);box-shadow:0 0 0 3px rgba(1,30,91,.12)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:12px;background:var(--navy);color:#fff;font:inherit;font-weight:700;padding:13px 20px;cursor:pointer;min-height:50px}
.btn:hover{background:var(--navy2)}.btn[disabled]{opacity:.6;cursor:wait}.btn-block{width:100%;margin-top:16px}
.err{background:var(--badbg);color:var(--bad);border-radius:10px;padding:10px 14px;font-size:14px;margin-bottom:6px}
.seg{display:grid;grid-template-columns:repeat(4,1fr);gap:4px;background:#eef1f6;border-radius:12px;padding:4px;margin-bottom:10px}
.seg button{border:0;background:transparent;border-radius:9px;padding:10px 4px;font:inherit;font-size:14px;font-weight:600;color:#475467;cursor:pointer}
.seg button.on{background:#fff;color:var(--navy);box-shadow:0 1px 3px rgba(0,0,0,.08)}
.sbar{display:flex;gap:8px}.sbar input{flex:1}
.msg{margin:16px 0 0;font-size:15px;color:var(--muted);text-align:center}
.reg{margin-top:14px}.reg-head{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:8px}
.reg-head .t{font-weight:700;flex:1;min-width:160px}.reg-head .m{font-size:13px;color:var(--muted);width:100%}
.badge{display:inline-block;border-radius:999px;padding:4px 10px;font-size:12.5px;font-weight:700}
.b-paid{background:var(--okbg);color:var(--ok)}.b-unpaid{background:var(--badbg);color:var(--bad)}.b-att{background:var(--okbg);color:var(--ok)}.b-reg{background:#e0e7ff;color:#3730a3}
.person{display:flex;align-items:center;gap:10px;border:1px solid var(--line);border-radius:12px;padding:12px;margin-top:8px}
.person.hit{border-color:var(--navy);box-shadow:0 0 0 2px rgba(1,30,91,.12)}
.person .info{flex:1;min-width:0}.person .n{font-weight:700}.person .s{font-size:13px;color:var(--muted);margin-top:2px}
.tk{font-weight:700;color:var(--navy)}
.done{font-size:13px;color:var(--ok);font-weight:700;text-align:right}.done small{display:block;color:var(--muted);font-weight:400}
.btn-att{min-height:44px;padding:10px 14px;font-size:14px;white-space:nowrap}
.toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);background:#1f2937;color:#fff;padding:12px 18px;border-radius:12px;font-size:14px;max-width:92%;display:none;z-index:9}
@media (max-width:480px){.seg button{font-size:12.5px}.person{flex-wrap:wrap}.person .act{width:100%}.btn-att{width:100%}.done{text-align:left}}
</style>
</head>
<body>
<div class="wrap">
<?php if (!$auth): ?>
  <div class="top"><h1><?= e($title) ?></h1></div>
  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="p" value="<?= e($page['slug']) ?>"><input type="hidden" name="action" value="login">
    <p style="margin:0 0 6px;color:var(--muted)">This page is for authorized volunteers. Enter the access code you received from the organizer.</p>
    <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
    <label for="vn">Your name</label><input type="text" id="vn" name="volunteer" required value="<?= e(post('volunteer')) ?>" placeholder="e.g. Ahmed">
    <label for="vc">Access code</label><input type="password" id="vc" name="code" required autocomplete="off">
    <button class="btn btn-block">Continue</button>
  </form>
<?php else: ?>
  <div class="top"><h1><?= e($title) ?></h1>
    <form method="post" class="who"><?= csrf_field() ?><input type="hidden" name="p" value="<?= e($page['slug']) ?>"><input type="hidden" name="action" value="logout">Volunteer: <b><?= e($auth['name']) ?></b><button>Log out</button></form></div>
  <div class="card">
    <div class="seg" role="tablist">
      <button type="button" class="on" data-by="ticket">Ticket #</button><button type="button" data-by="phone">Phone</button><button type="button" data-by="first_name">First name</button><button type="button" data-by="last_name">Last name</button>
    </div>
    <form class="sbar" id="sform"><input type="search" id="q" placeholder="Enter ticket number" autocomplete="off" inputmode="text" autofocus><button class="btn" id="sbtn">Search</button></form>
    <div id="out"><p class="msg">Search to verify a registration.</p></div>
  </div>
<?php endif; ?>
</div>
<div class="toast" id="toast"></div>
<?php if ($auth): ?>
<script>
(function () {
  var slug = <?= json_encode($page['slug']) ?>, csrf = document.querySelector('meta[name=csrf-token]').content, by = 'ticket';
  var ph = { ticket: 'Enter ticket number', phone: 'Enter phone number', first_name: 'Enter first name', last_name: 'Enter last name' };
  var out = document.getElementById('out'), q = document.getElementById('q');
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
  function toast(t) { var el = document.getElementById('toast'); el.textContent = t; el.style.display = 'block'; clearTimeout(el._t); el._t = setTimeout(function () { el.style.display = 'none'; }, 3500); }
  function post(data) {
    var fd = new FormData(); fd.append('csrf', csrf); fd.append('p', slug); Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(location.pathname + '?p=' + encodeURIComponent(slug), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (j.relogin) { location.reload(); } return j; }); });
  }
  document.querySelectorAll('.seg button').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('.seg button').forEach(function (x) { x.classList.remove('on'); }); b.classList.add('on');
      by = b.dataset.by; q.placeholder = ph[by]; q.setAttribute('inputmode', by === 'phone' ? 'tel' : 'text'); q.focus();
    });
  });
  function personHtml(p) {
    var status = p.attended_at
      ? '<div class="done">&#10003; Already attended<small>' + esc(p.attended_at_fmt || p.attended_at) + (p.attended_by ? ' &middot; by ' + esc(p.attended_by) : '') + '</small></div>'
      : '<button class="btn btn-att" data-type="' + p.type + '" data-id="' + p.id + '">Mark as Attended</button>';
    return '<div class="person' + (p.matched ? ' hit' : '') + '"><div class="info"><div class="n">' + esc((p.first_name + ' ' + p.last_name).trim() || '(no name)') + '</div>'
      + '<div class="s">' + esc(p.role) + (p.ticket ? ' &middot; Ticket <span class="tk">' + esc(p.ticket) + '</span>' : '') + '</div></div><div class="act">' + status + '</div></div>';
  }
  function render(list) {
    if (!list.length) { out.innerHTML = '<p class="msg"><b style="color:#b91c1c">Not registered.</b><br>No registration was found for this search.</p>'; return; }
    out.innerHTML = list.map(function (r) {
      return '<div class="reg"><div class="reg-head"><span class="badge b-reg">&#10003; Registered</span><span class="t">' + esc(r.registrant) + '</span>'
        + '<span class="badge ' + (r.payment === 'paid' ? 'b-paid' : 'b-unpaid') + '">' + esc(r.payment_label) + '</span>'
        + '<span class="m">' + esc(r.uid) + ' &middot; ' + esc(r.form) + (r.phone ? ' &middot; Phone ' + esc(r.phone) : '') + ' &middot; ' + r.people.length + ' ticket holder' + (r.people.length === 1 ? '' : 's') + '</span></div>'
        + r.people.map(personHtml).join('') + '</div>';
    }).join('');
  }
  document.getElementById('sform').addEventListener('submit', function (e) {
    e.preventDefault(); var v = q.value.trim(); if (!v) { q.focus(); return; }
    var b = document.getElementById('sbtn'); b.disabled = true; out.innerHTML = '<p class="msg">Searching...</p>';
    post({ action: 'search', by: by, q: v }).then(function (j) { if (j.ok) { render(j.results); } else { out.innerHTML = '<p class="msg">' + esc(j.message) + '</p>'; } })
      .catch(function () { out.innerHTML = '<p class="msg">Connection problem. Please try again.</p>'; }).finally(function () { b.disabled = false; });
  });
  out.addEventListener('click', function (e) {
    var b = e.target.closest('.btn-att'); if (!b) { return; }
    b.disabled = true; b.textContent = 'Saving...';
    post({ action: 'mark', type: b.dataset.type, id: b.dataset.id }).then(function (j) {
      if (!j.ok) { toast(j.message); b.disabled = false; b.textContent = 'Mark as Attended'; return; }
      b.parentNode.innerHTML = '<div class="done">&#10003; ' + (j.status === 'already' ? 'Already attended' : 'Attended') + '<small>' + esc(j.attended_at) + (j.attended_by ? ' &middot; by ' + esc(j.attended_by) : '') + '</small></div>';
      toast(j.message);
    }).catch(function () { toast('Connection problem. Please try again.'); b.disabled = false; b.textContent = 'Mark as Attended'; });
  });
})();
</script>
<?php endif; ?>
</body>
</html>
