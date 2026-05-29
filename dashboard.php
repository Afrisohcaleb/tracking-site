<?php
require_once '../core/auth.php';
require_once '../core/db.php';
requireAdmin();

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

$q         = trim($_GET['q']         ?? '');
$status    = trim($_GET['status']    ?? '');
$carrier   = trim($_GET['carrier']   ?? '');
$date_from = trim($_GET['date_from'] ?? '');
$date_to   = trim($_GET['date_to']   ?? '');
$sort      = in_array($_GET['sort'] ?? '', ['tracking_id','customer_name','carrier','status','eta_date','created_at'])
             ? $_GET['sort'] : 'created_at';
$dir       = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$page      = max(1, (int)($_GET['page'] ?? 1));
$per_page  = 8;

$where = []; $params = [];
if ($q)         { $where[] = "(tracking_id LIKE ? OR customer_name LIKE ? OR dest_city LIKE ? OR order_ref LIKE ?)"; $like = "%$q%"; $params = array_merge($params,[$like,$like,$like,$like]); }
if ($status && in_array($status,['pending','transit','delivered','failed'])) { $where[] = "status=?"; $params[] = $status; }
if ($carrier)   { $where[] = "carrier=?";      $params[] = $carrier; }
if ($date_from) { $where[] = "created_at>=?";  $params[] = $date_from.' 00:00:00'; }
if ($date_to)   { $where[] = "created_at<=?";  $params[] = $date_to.' 23:59:59'; }
$wsql   = $where ? 'WHERE '.implode(' AND ',$where) : '';

$count = $pdo->prepare("SELECT COUNT(*) FROM shipments $wsql");
$count->execute($params);
$total  = (int)$count->fetchColumn();
$pages  = max(1, ceil($total/$per_page));
$offset = ($page-1)*$per_page;

$stmt = $pdo->prepare("SELECT tracking_id,customer_name,customer_email,dest_city,dest_country,carrier,status,eta_date,created_at
    FROM shipments $wsql ORDER BY $sort $dir LIMIT ? OFFSET ?");
$stmt->execute(array_merge($params,[$per_page,$offset]));
$shipments = $stmt->fetchAll();

// Metrics
$mTransit   = $pdo->query("SELECT COUNT(*) FROM shipments WHERE status='transit'")->fetchColumn();
$mDelivered = $pdo->query("SELECT COUNT(*) FROM shipments WHERE status='delivered'")->fetchColumn();
$mFailed    = $pdo->query("SELECT COUNT(*) FROM shipments WHERE status='failed'")->fetchColumn();

$statusMeta = [
    'pending'   => ['label'=>'Processing', 'cls'=>'b-pending'],
    'transit'   => ['label'=>'In Transit', 'cls'=>'b-transit'],
    'delivered' => ['label'=>'Delivered',  'cls'=>'b-delivered'],
    'failed'    => ['label'=>'Failed',     'cls'=>'b-failed'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Dashboard — SwiftTrack Admin</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
<link rel="stylesheet" href="/swifttrack/public/assets/responsive.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500&family=DM+Mono:wght@400;500&display=swap');
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'DM Sans',sans-serif;background:#F7F7F5;color:#1a1a1a;min-height:100vh;}
a{text-decoration:none;color:inherit;}

/* NAV */
.navbar{display:flex;align-items:center;justify-content:space-between;padding:12px 24px;background:#fff;border-bottom:1px solid #EBEBEB;position:sticky;top:0;z-index:10;}
.brand{display:flex;align-items:center;gap:10px;}
.brand-icon{width:32px;height:32px;background:#1a1a2e;border-radius:7px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:16px;}
.brand-name{font-size:15px;font-weight:500;}
.nav-right{display:flex;align-items:center;gap:14px;font-size:13px;}
.nav-user{color:#666;}
.nav-links{display:flex;gap:4px;}
.nav-link{padding:6px 12px;border-radius:7px;font-size:13px;color:#555;transition:background .15s;}
.nav-link:hover,.nav-link.active{background:#F0F0EE;color:#1a1a1a;}
.nav-link.logout{color:#A32D2D;}
.nav-link.logout:hover{background:#FCEBEB;}

/* BODY */
.body{max-width:1100px;margin:0 auto;padding:1.75rem 24px 3rem;}
.page-title{font-size:20px;font-weight:500;letter-spacing:-.02em;margin-bottom:1.25rem;}

/* METRICS */
.metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:1.5rem;}
.metric{background:#fff;border:1px solid #EBEBEB;border-radius:10px;padding:14px 16px;}
.metric-label{font-size:12px;color:#888;margin-bottom:6px;display:flex;align-items:center;gap:5px;}
.metric-value{font-size:22px;font-weight:500;letter-spacing:-.02em;}
.metric-sub{font-size:12px;color:#aaa;margin-top:2px;}

/* TOOLBAR */
.toolbar{display:flex;align-items:center;gap:10px;margin-bottom:1rem;flex-wrap:wrap;}
.search-wrap{position:relative;flex:1;min-width:200px;}
.search-wrap i{position:absolute;left:10px;top:50%;transform:translateY(-50%);font-size:15px;color:#aaa;pointer-events:none;}
.search-input{width:100%;height:36px;padding:0 12px 0 32px;font-family:'DM Sans',sans-serif;font-size:13px;border:1px solid #E0E0E0;border-radius:8px;background:#fff;color:#1a1a1a;outline:none;}
.search-input:focus{border-color:#1a1a2e;box-shadow:0 0 0 3px rgba(26,26,46,.07);}
.filter-select,.date-input{height:36px;padding:0 10px;font-family:'DM Sans',sans-serif;font-size:13px;border:1px solid #E0E0E0;border-radius:8px;background:#fff;color:#1a1a1a;outline:none;cursor:pointer;}
.date-input{font-size:12px;width:138px;}
.date-sep{font-size:12px;color:#888;}
.btn{height:36px;padding:0 14px;border-radius:8px;font-family:'DM Sans',sans-serif;font-size:13px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:opacity .15s;}
.btn-outline{background:#fff;border:1px solid #E0E0E0;color:#1a1a1a;}
.btn-outline:hover{background:#F7F7F5;}
.btn-dark{background:#1a1a2e;border:none;color:#fff;}
.btn-dark:hover{opacity:.85;}
.btn-danger-sm{background:#FCEBEB;border:1px solid #F09595;color:#A32D2D;height:28px;padding:0 10px;font-size:12px;}

/* TABLE */
.table-card{background:#fff;border:1px solid #EBEBEB;border-radius:12px;overflow:hidden;}
.result-bar{padding:8px 16px;font-size:12px;color:#888;background:#FAFAFA;border-bottom:1px solid #EBEBEB;display:flex;justify-content:space-between;align-items:center;}
table{width:100%;border-collapse:collapse;font-size:13px;}
thead th{padding:10px 14px;text-align:left;font-size:12px;font-weight:500;color:#888;border-bottom:1px solid #EBEBEB;background:#FAFAFA;white-space:nowrap;}
thead th a{color:#888;display:flex;align-items:center;gap:4px;}
thead th a:hover{color:#1a1a1a;}
tbody tr{border-bottom:1px solid #F5F5F5;transition:background .1s;}
tbody tr:last-child{border-bottom:none;}
tbody tr:hover{background:#FAFAFA;}
td{padding:11px 14px;vertical-align:middle;}
.mono{font-family:'DM Mono',monospace;font-size:12px;letter-spacing:.02em;}
.badge{font-size:11px;font-weight:500;padding:3px 9px;border-radius:20px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap;}
.bdot{width:5px;height:5px;border-radius:50%;background:currentColor;}
.b-transit{background:#E6F1FB;color:#185FA5;}
.b-delivered{background:#EAF3DE;color:#3B6D11;}
.b-pending{background:#FAEEDA;color:#854F0B;}
.b-failed{background:#FCEBEB;color:#A32D2D;}
.row-actions{display:flex;gap:5px;opacity:0;transition:opacity .15s;}
tbody tr:hover .row-actions{opacity:1;}
.icon-btn{width:28px;height:28px;border:1px solid #E0E0E0;border-radius:6px;background:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:14px;color:#888;transition:background .1s;text-decoration:none;}
.icon-btn:hover{background:#F7F7F5;color:#1a1a1a;}
.icon-btn.danger{color:#A32D2D;border-color:#F09595;}
.icon-btn.danger:hover{background:#FCEBEB;}
.td-meta{font-size:11px;color:#aaa;margin-top:1px;}

/* PAGINATION */
.pagination{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-top:1px solid #EBEBEB;}
.page-info{font-size:13px;color:#888;}
.page-btns{display:flex;gap:5px;}
.page-btn{width:30px;height:30px;border:1px solid #E0E0E0;border-radius:6px;background:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;color:#1a1a1a;text-decoration:none;transition:background .1s;}
.page-btn:hover{background:#F7F7F5;}
.page-btn.active{background:#1a1a2e;color:#fff;border-color:#1a1a2e;}

/* DELETE MODAL */
.modal-backdrop{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:100;align-items:center;justify-content:center;padding:1rem;}
.modal-backdrop.open{display:flex;}
.modal{background:#fff;border:1px solid #F09595;border-radius:12px;padding:1.5rem;width:100%;max-width:380px;}
.modal-icon{width:44px;height:44px;border-radius:50%;background:#FCEBEB;display:flex;align-items:center;justify-content:center;font-size:22px;color:#A32D2D;margin-bottom:12px;}
.modal-title{font-size:15px;font-weight:500;margin-bottom:5px;}
.modal-sub{font-size:13px;color:#666;margin-bottom:1rem;line-height:1.5;}
.modal-summary{background:#F7F7F5;border:1px solid #EBEBEB;border-radius:8px;padding:12px;margin-bottom:1rem;font-size:13px;}
.modal-summary div{display:flex;justify-content:space-between;margin-bottom:4px;}
.modal-summary div:last-child{margin-bottom:0;}
.modal-summary span{color:#888;font-size:12px;}
.confirm-label{font-size:13px;margin-bottom:6px;}
.confirm-label strong{color:#A32D2D;}
.confirm-input{width:100%;height:38px;padding:0 12px;font-family:'DM Mono',monospace;font-size:13px;border:1px solid #E0E0E0;border-radius:8px;outline:none;letter-spacing:.04em;}
.confirm-input:focus{border-color:#1a1a2e;}
.modal-footer{display:flex;gap:8px;justify-content:flex-end;margin-top:1rem;}
.btn-ghost{height:36px;padding:0 14px;border:1px solid #E0E0E0;background:#fff;border-radius:8px;font-family:'DM Sans',sans-serif;font-size:13px;cursor:pointer;}
.btn-ghost:hover{background:#F7F7F5;}
.btn-danger{height:36px;padding:0 14px;background:#A32D2D;border:none;border-radius:8px;font-family:'DM Sans',sans-serif;font-size:13px;color:#fff;cursor:pointer;opacity:.4;}
.btn-danger.ready{opacity:1;}
.btn-danger.ready:hover{opacity:.85;}

.empty{text-align:center;padding:3rem;color:#aaa;font-size:14px;}
</style>
</head>
<body>

<nav class="navbar">
  <div class="brand">
    <div class="brand-icon"><i class="ti ti-package"></i></div>
    <div class="brand-name">SwiftTrack</div>
  </div>
  <div class="nav-right">
    <div class="nav-links">
      <a class="nav-link active" href="dashboard.php"><i class="ti ti-layout-dashboard"></i> Dashboard</a>
      <a class="nav-link" href="shipments/create.php"><i class="ti ti-plus"></i> New shipment</a>
      <a class="nav-link" href="support/inbox.php"><i class="ti ti-headset"></i> Support</a>
      <?php if ($_SESSION['role'] === 'super_admin'): ?>
      <a class="nav-link" href="staff/index.php"><i class="ti ti-users"></i> Staff</a>
      <?php endif; ?>
    </div>
    <span class="nav-user"><i class="ti ti-user" style="font-size:13px"></i> <?= htmlspecialchars($_SESSION['name']) ?></span>
    <a class="nav-link logout" href="logout.php"><i class="ti ti-logout"></i> Logout</a>
  </div>
</nav>

<div class="body">
  <div class="page-title">Shipments</div>

  <!-- Metrics -->
  <div class="metrics">
    <div class="metric">
      <div class="metric-label"><i class="ti ti-package" style="font-size:13px"></i> Total shipments</div>
      <div class="metric-value"><?= $total ?></div>
      <div class="metric-sub">All time</div>
    </div>
    <div class="metric">
      <div class="metric-label"><i class="ti ti-truck" style="font-size:13px"></i> In transit</div>
      <div class="metric-value" style="color:#185FA5"><?= $mTransit ?></div>
      <div class="metric-sub">Currently moving</div>
    </div>
    <div class="metric">
      <div class="metric-label"><i class="ti ti-circle-check" style="font-size:13px"></i> Delivered</div>
      <div class="metric-value" style="color:#3B6D11"><?= $mDelivered ?></div>
      <div class="metric-sub">Completed</div>
    </div>
    <div class="metric">
      <div class="metric-label"><i class="ti ti-alert-circle" style="font-size:13px"></i> Issues</div>
      <div class="metric-value" style="color:#A32D2D"><?= $mFailed ?></div>
      <div class="metric-sub">Failed / delayed</div>
    </div>
  </div>

  <!-- Toolbar -->
  <form method="GET" action="dashboard.php">
    <div class="toolbar">
      <div class="search-wrap">
        <i class="ti ti-search"></i>
        <input class="search-input" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search ID, customer, destination…" />
      </div>
      <select class="filter-select" name="status" onchange="this.form.submit()">
        <option value="">All statuses</option>
        <?php foreach (['transit'=>'In Transit','delivered'=>'Delivered','pending'=>'Processing','failed'=>'Failed'] as $v=>$l): ?>
          <option value="<?= $v ?>" <?= $status===$v?'selected':'' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
      <select class="filter-select" name="carrier" onchange="this.form.submit()">
        <option value="">All carriers</option>
        <?php foreach (['DHL','FedEx','UPS','ARAMEX','DPD'] as $c): ?>
          <option value="<?= $c ?>" <?= $carrier===$c?'selected':'' ?>><?= $c ?></option>
        <?php endforeach; ?>
      </select>
      <span class="date-sep">From</span>
      <input class="date-input" type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" onchange="this.form.submit()">
      <span class="date-sep">to</span>
      <input class="date-input" type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" onchange="this.form.submit()">
      <button type="submit" class="btn btn-dark"><i class="ti ti-search"></i> Filter</button>
      <?php if ($q||$status||$carrier||$date_from||$date_to): ?>
        <a href="dashboard.php" class="btn btn-outline"><i class="ti ti-x"></i> Clear</a>
      <?php endif; ?>
      <a href="shipments/export.php?<?= htmlspecialchars(http_build_query(['q'=>$q,'status'=>$status,'carrier'=>$carrier,'date_from'=>$date_from,'date_to'=>$date_to])) ?>" class="btn btn-outline"><i class="ti ti-download"></i> Export CSV</a>
      <a href="shipments/create.php" class="btn btn-dark"><i class="ti ti-plus"></i> New shipment</a>
    </div>
  </form>

  <!-- Table -->
  <div class="table-card">
    <div class="result-bar">
      <span><?= $total ?> shipment<?= $total!==1?'s':'' ?><?= ($q||$status||$carrier||$date_from||$date_to)?' (filtered)':'' ?></span>
    </div>
    <table>
      <thead>
        <tr>
          <th><a href="?<?= http_build_query(array_merge($_GET,['sort'=>'tracking_id','dir'=>$sort==='tracking_id'&&$dir==='ASC'?'desc':'asc'])) ?>">Tracking ID</a></th>
          <th><a href="?<?= http_build_query(array_merge($_GET,['sort'=>'customer_name','dir'=>$sort==='customer_name'&&$dir==='ASC'?'desc':'asc'])) ?>">Customer</a></th>
          <th>Destination</th>
          <th><a href="?<?= http_build_query(array_merge($_GET,['sort'=>'carrier','dir'=>$sort==='carrier'&&$dir==='ASC'?'desc':'asc'])) ?>">Carrier</a></th>
          <th><a href="?<?= http_build_query(array_merge($_GET,['sort'=>'status','dir'=>$sort==='status'&&$dir==='ASC'?'desc':'asc'])) ?>">Status</a></th>
          <th><a href="?<?= http_build_query(array_merge($_GET,['sort'=>'eta_date','dir'=>$sort==='eta_date'&&$dir==='ASC'?'desc':'asc'])) ?>">ETA</a></th>
          <th><a href="?<?= http_build_query(array_merge($_GET,['sort'=>'created_at','dir'=>$sort==='created_at'&&$dir==='ASC'?'desc':'asc'])) ?>">Created</a></th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($shipments)): ?>
          <tr><td colspan="8"><div class="empty"><i class="ti ti-inbox" style="font-size:28px;display:block;margin-bottom:8px;opacity:.3"></i>No shipments found<?= ($q||$status||$carrier)?'. Try clearing your filters':'. Create one to get started' ?>.</div></td></tr>
        <?php else: ?>
          <?php foreach ($shipments as $s):
            $m = $statusMeta[$s['status']] ?? ['label'=>$s['status'],'cls'=>''];
          ?>
          <tr>
            <td data-label="Tracking ID"><span class="mono"><?= htmlspecialchars($s['tracking_id']) ?></span></td>
            <td data-label="Customer">
              <?= htmlspecialchars($s['customer_name']) ?>
              <div class="td-meta"><?= htmlspecialchars($s['customer_email']) ?></div>
            </td>
            <td data-label="Destination" style="color:#666"><?= htmlspecialchars($s['dest_city']) ?>, <?= htmlspecialchars($s['dest_country']) ?></td>
            <td data-label="Carrier"><?= htmlspecialchars($s['carrier']) ?></td>
            <td data-label="Status"><span class="badge <?= $m['cls'] ?>"><span class="bdot"></span><?= $m['label'] ?></span></td>
            <td data-label="ETA" style="color:#666"><?= htmlspecialchars($s['eta_date']) ?></td>
            <td data-label="Created" style="color:#666"><?= date('d M Y', strtotime($s['created_at'])) ?></td>
            <td data-label="Actions">
              <div class="row-actions">
                <a class="icon-btn" href="shipments/timeline.php?id=<?= urlencode($s['tracking_id']) ?>" title="Timeline"><i class="ti ti-route"></i></a>
                <a class="icon-btn" href="shipments/edit.php?id=<?= urlencode($s['tracking_id']) ?>" title="Edit"><i class="ti ti-edit"></i></a>
                <button class="icon-btn danger" title="Delete" onclick="openDelete('<?= htmlspecialchars($s['tracking_id']) ?>','<?= htmlspecialchars($s['customer_name']) ?>')"><i class="ti ti-trash"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>

    <!-- Pagination -->
    <div class="pagination">
      <div class="page-info">
        <?php if ($total > 0): ?>
          Showing <?= ($page-1)*$per_page+1 ?>–<?= min($page*$per_page,$total) ?> of <?= $total ?>
        <?php endif; ?>
      </div>
      <div class="page-btns">
        <?php for ($i=1;$i<=$pages;$i++): ?>
          <a class="page-btn <?= $i===$page?'active':'' ?>" href="?<?= http_build_query(array_merge($_GET,['page'=>$i])) ?>"><?= $i ?></a>
        <?php endfor; ?>
      </div>
    </div>
  </div>
</div>

<!-- Delete modal -->
<div class="modal-backdrop" id="deleteModal">
  <div class="modal">
    <div class="modal-icon"><i class="ti ti-trash"></i></div>
    <div class="modal-title">Delete shipment?</div>
    <div class="modal-sub">This cannot be undone. All timeline events will also be deleted.</div>
    <div class="modal-summary">
      <div><span>Tracking ID</span><strong id="mTrackId" style="font-family:'DM Mono',monospace;font-size:12px;"></strong></div>
      <div><span>Customer</span><strong id="mCustomer"></strong></div>
    </div>
    <div class="confirm-label">Type <strong id="mConfirmLabel"></strong> to confirm</div>
    <input class="confirm-input" id="confirmInput" type="text" placeholder="Type tracking ID…" oninput="checkConfirm()">
    <div class="modal-footer">
      <button class="btn-ghost" onclick="closeDelete()">Cancel</button>
      <form method="POST" action="shipments/delete.php" id="deleteForm">
        <input type="hidden" name="shipment_id" id="deleteShipmentId">
        <input type="hidden" name="confirm_id"  id="deleteConfirmId">
        <button type="submit" class="btn-danger" id="deleteBtn" disabled>Delete permanently</button>
      </form>
    </div>
  </div>
</div>

<script>
let targetId = '';
function openDelete(trackingId, customer) {
  targetId = trackingId;
  document.getElementById('mTrackId').textContent       = trackingId;
  document.getElementById('mCustomer').textContent      = customer;
  document.getElementById('mConfirmLabel').textContent  = trackingId;
  document.getElementById('confirmInput').value         = '';
  document.getElementById('deleteBtn').classList.remove('ready');
  document.getElementById('deleteBtn').disabled         = true;
  document.getElementById('deleteModal').classList.add('open');
}
function closeDelete() {
  document.getElementById('deleteModal').classList.remove('open');
}
function checkConfirm() {
  const val   = document.getElementById('confirmInput').value.trim().toUpperCase();
  const match = val === targetId.toUpperCase();
  const btn   = document.getElementById('deleteBtn');
  btn.classList.toggle('ready', match);
  btn.disabled = !match;
  if (match) {
    document.getElementById('deleteShipmentId').value = targetId;
    document.getElementById('deleteConfirmId').value  = targetId;
  }
}
document.getElementById('deleteModal').addEventListener('click', function(e){
  if (e.target === this) closeDelete();
});
</script>
</body>
</html>
