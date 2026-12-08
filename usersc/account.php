<?php
// This is a user-facing page
/*
UserSpice
An Open Source PHP User Management System
by the UserSpice Team at http://UserSpice.com

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/
require_once '../users/init.php';
if (!securePage(Server::get('PHP_SELF'))) {
  die();
}

require_once $abs_us_root . $us_url_root . 'users/includes/template/prep.php';
$hooks = getMyHooks();
if ($hooks['bottom'] == []) {
  $resize = [];
} else {
  $resize = [];
}
includeHook($hooks, 'pre');
require_once $abs_us_root . $us_url_root . 'usersc/includes/container_functions.php';

// Container Flow: save the user's active warehouse (only matters when they have 2+)
if (!empty($_POST['set_active_warehouse'])) {
  if (!Token::check(Input::get('csrf'))) {
    include $abs_us_root . $us_url_root . 'usersc/scripts/token_error.php';
  }
  setActiveWarehouse((int) $user->data()->id, (int) ($_POST['active_warehouse'] ?? 0));
  usSuccess('Active warehouse updated');
  Redirect::to(Server::get('PHP_SELF'));
}

if (!empty($_POST['uncloak'])) {
  if (!Token::check(Input::get('csrf'))) {
    include $abs_us_root . $us_url_root . 'usersc/scripts/token_error.php';
  }
  logger($user->data()->id, 'Cloaking', 'Attempting Uncloak');
  $res = endCloak();
  if ($res['ok']) {
    usSuccess("You are now you");
    Redirect::to($us_url_root . 'users/admin.php?view=users');
  } else {
    usError("Something went wrong. Please login again");
    Redirect::to($us_url_root . 'users/logout.php');
  }
}

$grav = fetchProfilePicture($user->data()->id);
$raw = date_parse($user->data()->join_date);
$signupdate = $raw['month'] . '/' . $raw['year'];
// Container Flow: always use the two-column layout (profile card left, My Containers right)
{
  $resize = [
    'cardClass' => 'col-lg-4 col-xl-3',
    'nameSize' => '',
    'sinceSize' => '',
  ];
}

// ===== Container Flow: active warehouse (only for users tagged for 2+) =====
$cf_tagged_ids = getUserTaggedWarehouseIds((int) $user->data()->id);
$cf_active_wh  = getActiveWarehouseId((int) $user->data()->id);
$cf_wh_options = [];
if (count($cf_tagged_ids) > 1) {
  foreach (getWarehouses(false) as $w) {
    if (in_array((int) $w->id, $cf_tagged_ids, true)) $cf_wh_options[(int) $w->id] = $w->name;
  }
}

// ===== Container Flow: containers created by this user =====
$cf_list = [];
$cf_counts = ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'reviewed' => 0];
$cf_total = 0;
$cf_limit = 25;
$cf_badge = [
  'pending'     => ['#f59e0b', 'Pending'],
  'in_progress' => ['#3b82f6', 'In Progress'],
  'completed'   => ['#0067b8', 'Completed'],
  'reviewed'    => ['#10b981', 'Reviewed'],
];
try {
  $cf_db  = DB::getInstance();
  $cf_uid = (int) $user->data()->id;
  $rows = $cf_db->query("SELECT status, COUNT(*) AS n FROM containers WHERE created_by = ? GROUP BY status", [$cf_uid])->results() ?: [];
  foreach ($rows as $r) { if (isset($cf_counts[$r->status])) $cf_counts[$r->status] = (int) $r->n; }
  $cf_total = array_sum($cf_counts);
  $cf_list = $cf_db->query(
    "SELECT c.id, c.container_number, c.type, c.status, c.created_at, cu.name AS customer_name
       FROM containers c
       LEFT JOIN customers cu ON cu.id = c.customer_id
      WHERE c.created_by = ?
      ORDER BY c.created_at DESC
      LIMIT {$cf_limit}", [$cf_uid])->results() ?: [];
} catch (\Throwable $e) {
  $cf_list = [];
}
?>

<div class="container">

  <!-- Account settings: collapsed by default so the containers are front and center -->
  <div class="card mt-2 mb-3">
    <div class="card-header d-flex align-items-center justify-content-between" id="acctToggle" role="button" tabindex="0" aria-expanded="false" aria-controls="acctBody" style="cursor:pointer;">
      <span class="d-flex align-items-center">
        <img src="<?= safeReturn($grav, true); ?>" width="34" height="34" alt="profile thumbnail" class="profile-replacer rounded-circle me-2 mr-2" style="object-fit:cover;">
        <strong><?= safeReturn($user->data()->fname, true) . ' ' . safeReturn($user->data()->lname, true); ?></strong>
        <span class="text-muted ms-2 ml-2">@<?= safeReturn($user->data()->username, true) ?></span>
      </span>
      <span class="small text-muted">Account settings <i class="fa fa-chevron-down" id="acctChev" style="transition:transform .2s;"></i></span>
    </div>
    <div id="acctBody" class="card-body" style="display:none;">
      <div class="text-center" style="max-width:360px;margin:0 auto;">
        <p><a href="<?= $us_url_root ?>users/user_settings.php" class="btn btn-primary btn-block d-block mt-1"><?= lang('ACCT_EDIT'); ?></a></p>
        <?php if($settings->passkeys > 0){ ?>
          <p><a href="<?= $us_url_root ?>users/passkeys.php" class="btn btn-primary btn-block d-block mt-1"><?= lang('PASSKEYS_MANAGE_TITLE'); ?></a></p>
        <?php } ?>
        <?php if(isset($settings->totp) && $settings->totp > 0){ ?>
           <p><a href="<?= $us_url_root ?>users/totp_management.php" class="btn btn-primary btn-block d-block mt-1"><?= lang('ACCT_2FA'); ?></a></p>
        <?php } ?>

        <?php if (isCloaked()) { ?>
          <form class="" action="" method="post">
            <?= tokenHere(); ?>
            <input type="hidden" name="uncloak" value="Uncloak!">
            <button class="btn btn-danger btn-block d-block w-100 mb-3" role="submit">Uncloak</button>
          </form>
        <?php  } //end cloak button ?>
        <?php includeHook($hooks, 'body'); ?>
        <div class="px-2 rounded mt-2"><span class="join small"><?= lang('ACCT_SINCE'); ?>: <?= $signupdate; ?></span></div>
      </div>
    </div>
  </div>

  <?php if (count($cf_wh_options) > 1) { ?>
  <!-- Container Flow: active warehouse picker -->
  <div class="card mb-3">
    <div class="card-body">
      <form method="post" action="" class="row g-2 align-items-end">
        <?= tokenHere(); ?>
        <input type="hidden" name="set_active_warehouse" value="1">
        <div class="col-12 col-md-6">
          <label for="active_warehouse" class="form-label mb-1"><strong>Active warehouse</strong></label>
          <select name="active_warehouse" id="active_warehouse" class="form-control form-select">
            <option value="0" <?= $cf_active_wh === null ? 'selected' : '' ?>>All my warehouses (<?= htmlspecialchars(implode(', ', $cf_wh_options)) ?>)</option>
            <?php foreach ($cf_wh_options as $wid => $wname) { ?>
              <option value="<?= (int) $wid ?>" <?= $cf_active_wh === $wid ? 'selected' : '' ?>><?= htmlspecialchars($wname) ?></option>
            <?php } ?>
          </select>
        </div>
        <div class="col-12 col-md-auto">
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
        <div class="col-12">
          <div class="small text-muted">Your dashboards and container lists show only this warehouse. Review emails for your other warehouses still reach you.</div>
        </div>
      </form>
    </div>
  </div>
  <?php } ?>

  <!-- Container Flow: My Containers -->
  <div class="card mb-4">
    <div class="card-header"><strong>My Containers</strong> <span class="text-muted">(<?= (int) $cf_total ?> created)</span></div>
    <div class="card-body">
      <div class="row text-center mb-3">
        <?php foreach ($cf_badge as $key => [$color, $label]) { ?>
        <div class="col-6 col-md-3 mb-2">
          <div style="border-top:3px solid <?= $color ?>;padding-top:6px;">
            <div style="font-size:24px;font-weight:700;color:<?= $color ?>;line-height:1;"><?= $cf_counts[$key] ?></div>
            <div class="small text-muted"><?= $label ?></div>
          </div>
        </div>
        <?php } ?>
      </div>

      <?php if (empty($cf_list)) { ?>
        <p class="text-muted mb-0">You haven't created any containers yet.</p>
      <?php } else { ?>
      <div class="table-responsive">
        <table class="table table-sm table-striped align-middle mb-2">
          <thead>
            <tr><th>Container</th><th>Type</th><th>Client</th><th>Status</th><th>Created</th></tr>
          </thead>
          <tbody>
          <?php foreach ($cf_list as $c) { [$color, $label] = $cf_badge[$c->status] ?? ['#6b7280', ucfirst($c->status)]; ?>
            <tr>
              <td><a href="<?= $us_url_root ?>usersc/container_view.php?id=<?= (int) $c->id ?>"><strong><?= htmlspecialchars($c->container_number) ?></strong></a></td>
              <td><?= htmlspecialchars(ucfirst($c->type)) ?></td>
              <td><?= htmlspecialchars($c->customer_name ?? '—') ?></td>
              <td><span style="display:inline-block;padding:2px 8px;border-radius:4px;font-size:12px;font-weight:600;color:#fff;background:<?= $color ?>;"><?= $label ?></span></td>
              <td><?= date('M j, Y', strtotime($c->created_at)) ?></td>
            </tr>
          <?php } ?>
          </tbody>
        </table>
      </div>
      <?php if ($cf_total > $cf_limit) { ?>
        <p class="small text-muted mb-0">Showing your latest <?= $cf_limit ?> of <?= (int) $cf_total ?>.</p>
      <?php } ?>
      <?php } ?>
    </div>
  </div>

  <?php includeHook($hooks, 'bottom'); ?>
</div>

<script>
(function () {
  var t = document.getElementById('acctToggle');
  var b = document.getElementById('acctBody');
  var c = document.getElementById('acctChev');
  function toggle() {
    var open = b.style.display === 'none';
    b.style.display = open ? 'block' : 'none';
    c.style.transform = open ? 'rotate(180deg)' : '';
    t.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  t.addEventListener('click', toggle);
  t.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); } });
})();
</script>

<?php require_once $abs_us_root . $us_url_root . 'users/includes/html_footer.php'; ?>
