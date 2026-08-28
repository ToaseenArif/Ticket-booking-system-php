<?php
/**
 * attraction-details.php
 * Comprehensive Attraction Showcase with Local Certified Tour Guides & Booking Flow.
 */

require_once __DIR__ . '/config.php';

$att_id = (int)($_GET['id'] ?? 0);
if ($att_id <= 0) {
    header('Location: attractions.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM attractions WHERE id = :id AND status != "inactive"');
$stmt->execute(['id' => $att_id]);
$attraction = $stmt->fetch();

if (!$attraction) {
    header('Location: attractions.php');
    exit;
}

// Fetch certified guides available for this city / region
$gStmt = $pdo->prepare('SELECT * FROM guides WHERE city = :city AND status = "Available" ORDER BY experience_years DESC, price ASC');
$gStmt->execute(['city' => $attraction['city']]);
$cityGuides = $gStmt->fetchAll();

// If no guides in exact city, fetch other available top guides
if (empty($cityGuides)) {
    $gStmtAll = $pdo->query('SELECT * FROM guides WHERE status = "Available" ORDER BY experience_years DESC LIMIT 4');
    $cityGuides = $gStmtAll->fetchAll();
    $isGeneralGuides = true;
} else {
    $isGeneralGuides = false;
}

$full_nav = false;
$page_title = $attraction['name'] . ' — Attractions & Tour Guides — Wayfare';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<!-- Leaflet.js + OpenStreetMap (No Google Maps API Key Needed) -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<style>
  #single-attraction-map {
    height: 280px;
    width: 100%;
    border-radius: 12px;
    border: 1px solid #cbd5e1;
    margin-top: 18px;
    z-index: 1;
  }
  .att-hero {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 32px;
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    margin-bottom: 40px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.04);
  }
  @media (max-width: 860px) {
    .att-hero { grid-template-columns: 1fr; }
  }
  .att-hero-img-wrap {
    background: #0f172a;
    min-height: 320px;
    position: relative;
  }
  .att-hero-img-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }
  .att-hero-content {
    padding: 32px 32px 32px 0;
    display: flex;
    flex-direction: column;
    justify-content: center;
  }
  @media (max-width: 860px) {
    .att-hero-content { padding: 24px; }
  }
  .guide-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
  }
  .guide-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
  }
  .guide-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.08);
  }
  .guide-header {
    display: flex;
    gap: 14px;
    align-items: center;
    margin-bottom: 14px;
  }
  .guide-avatar {
    width: 58px;
    height: 58px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid var(--primary);
    background: #f1f5f9;
  }
  .guide-info h4 {
    margin: 0 0 2px 0;
    font-size: 17px;
    font-weight: 700;
    color: var(--dark);
  }
  .guide-info span {
    font-size: 12.5px;
    color: var(--gray);
  }
  .guide-meta-pill {
    display: inline-block;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11.5px;
    color: #475569;
    margin-bottom: 4px;
  }
  .modal-overlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(15, 23, 42, 0.7);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 1000;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.2s ease, visibility 0.2s ease;
  }
  .modal-overlay.active {
    opacity: 1;
    visibility: visible;
  }
  .modal-box {
    background: #fff;
    border-radius: 16px;
    width: 100%;
    max-width: 540px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 28px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.25);
    position: relative;
  }
</style>
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<section class="section" style="padding-top: 24px;">
  <!-- BREADCRUMB -->
  <div style="margin-bottom: 16px; font-size: 13px; color: var(--gray);">
    <a href="index.php" style="color:var(--gray); text-decoration:none;">Home</a> &rsaquo;
    <a href="attractions.php" style="color:var(--gray); text-decoration:none;">Attractions</a> &rsaquo;
    <a href="attractions.php?city=<?= urlencode($attraction['city']) ?>" style="color:var(--gray); text-decoration:none;"><?= h($attraction['city']) ?></a> &rsaquo;
    <strong style="color:var(--dark);"><?= h($attraction['name']) ?></strong>
  </div>

  <!-- ATTRACTION HERO -->
  <div class="att-hero">
    <div class="att-hero-img-wrap">
      <img src="<?= h($attraction['image'] ?: 'images.jpg') ?>" alt="<?= h($attraction['name']) ?>" onerror="this.src='images.jpg'">
    </div>
    <div class="att-hero-content">
      <div style="display:flex; gap:8px; margin-bottom:8px;">
        <span class="route-tag" style="background:#e0f2fe; color:#0369a1;"><?= h($attraction['category']) ?></span>
        <span class="route-tag" style="background:#f1f5f9; color:#475569;">📍 <?= h($attraction['city']) ?>, <?= h($attraction['province']) ?></span>
      </div>

      <h1 style="font-family:'Big Shoulders Display',sans-serif; font-size:38px; font-weight:900; color:var(--dark); margin:0 0 10px 0; line-height:1.15;">
        <?= h($attraction['name']) ?>
      </h1>

      <p style="font-size:13px; color:var(--gray); margin-bottom:16px;">
        📌 <strong>Location:</strong> <?= h($attraction['location'] ?: $attraction['city']) ?>
      </p>

      <p style="font-size:15px; line-height:1.6; color:#334155; margin-bottom:20px;">
        <?= nl2br(h($attraction['description'])) ?>
      </p>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; background:#f8fafc; border:1px solid #e2e8f0; padding:16px; border-radius:12px; margin-bottom:20px;">
        <div>
          <span style="font-size:12px; color:var(--gray); display:block;">🕒 Visiting Hours</span>
          <strong style="color:var(--dark); font-size:14px;"><?= h($attraction['opening_time']) ?> &ndash; <?= h($attraction['closing_time']) ?></strong>
        </div>
        <div>
          <span style="font-size:12px; color:var(--gray); display:block;">🎟️ Entry Fee</span>
          <strong style="color:var(--primary); font-size:16px;">
            <?= (float)$attraction['entry_price'] > 0 ? 'Rs ' . number_format($attraction['entry_price']) : 'Free Entry' ?>
          </strong>
        </div>
      </div>

      <div>
        <a href="#guides-section" class="btn" style="padding:12px 24px;">
          Hire a Local Tour Guide &darr;
        </a>
      </div>

      <!-- MAP LOCATION PIN (PART 20) -->
      <div style="margin-top:20px;">
        <span style="font-weight:700; font-size:13px; color:var(--dark);">📍 Location &amp; Directions (OpenStreetMap)</span>
        <div id="single-attraction-map"></div>
      </div>
    </div>
  </div>

  <!-- AVAILABLE GUIDES SECTION -->
  <div id="guides-section" style="margin-top: 40px;">
    <div class="section-head" style="text-align:left; margin-bottom:24px;">
      <p class="eyebrow">Local Experts &amp; Historians</p>
      <h2>Available Tour Guides for <?= h($attraction['city']) ?></h2>
      <p class="results-summary">
        <?= $isGeneralGuides ? 'Showing verified regional guides available for booking to ' . h($attraction['city']) . '.' : 'Verified local tour guides based in ' . h($attraction['city']) . ' ready to accompany your visit.' ?>
      </p>
    </div>

    <?php if (!empty($cityGuides)): ?>
      <div class="guide-card-grid">
        <?php foreach ($cityGuides as $guide): ?>
          <div class="guide-card">
            <div class="guide-header">
              <img src="<?= h($guide['profile_image'] ?: 'folk.jpg') ?>" alt="<?= h($guide['name']) ?>" class="guide-avatar" onerror="this.src='folk.jpg'">
              <div class="guide-info">
                <h4><?= h($guide['name']) ?></h4>
                <span>📍 <?= h($guide['city']) ?> &bull; <?= (int)$guide['experience_years'] ?> Yrs Exp</span>
              </div>
            </div>

            <div style="margin-bottom:12px;">
              <span class="guide-meta-pill">🗣️ <?= h($guide['languages']) ?></span>
              <span class="guide-meta-pill" style="background:#ecfdf5; color:#065f46; border-color:#a7f3d0;">✓ Verified Guide</span>
            </div>

            <p style="font-size:13px; color:#475569; line-height:1.5; margin-bottom:16px; flex-grow:1;">
              <?= h($guide['description']) ?>
            </p>

            <div style="display:flex; justify-content:space-between; align-items:center; padding-top:14px; border-top:1px solid #f1f5f9;">
              <div>
                <span style="font-size:11px; color:var(--gray); display:block;">Guide Fee:</span>
                <strong style="font-size:16px; color:var(--dark);">Rs <?= number_format($guide['price']) ?></strong>
                <span style="font-size:11px; color:var(--gray);"> / day</span>
              </div>

              <button type="button" class="btn" style="padding:8px 16px; font-size:12.5px;" 
                      onclick="openGuideBookingModal(<?= (int)$guide['id'] ?>, '<?= addslashes($guide['name']) ?>', <?= (float)$guide['price'] ?>, '<?= addslashes($attraction['name']) ?>', <?= (int)$attraction['id'] ?>)">
                Hire Guide
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="card" style="text-align:center; padding:40px 20px;">
        <p>No guides currently available for this city.</p>
        <a href="guides.php" class="btn">Browse All Tour Guides</a>
      </div>
    <?php endif; ?>
  </div>

</section>

<!-- HIRE GUIDE MODAL -->
<div class="modal-overlay" id="guideModal" onclick="if(event.target===this) closeGuideModal()">
  <div class="modal-box">
    <button type="button" onclick="closeGuideModal()" style="position:absolute; top:16px; right:16px; background:none; border:none; font-size:22px; cursor:pointer; color:#64748b;">&times;</button>
    
    <p class="eyebrow" style="margin-bottom:4px;">Guide Reservation</p>
    <h3 style="font-size:22px; margin:0 0 16px 0;" id="m-guide-name">Hire Tour Guide</h3>

    <form method="post" action="results.php" id="guideHireForm">
      <input type="hidden" name="hire_guide" value="1">
      <input type="hidden" name="guide_id" id="m-guide-id" value="">
      <input type="hidden" name="attraction_id" id="m-attraction-id" value="<?= (int)$attraction['id'] ?>">

      <div class="info-box" style="margin-bottom:16px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px;">
        <div style="display:flex; justify-content:space-between; margin-bottom:6px; font-size:13.5px;">
          <span style="color:var(--gray);">Selected Sight:</span>
          <strong><?= h($attraction['name']) ?></strong>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:13.5px;">
          <span style="color:var(--gray);">Daily Guide Fee:</span>
          <strong style="color:var(--primary);" id="m-guide-fee-display">Rs 0</strong>
        </div>
      </div>

      <div class="field">
        <label for="m-visit-date">Visit Date</label>
        <input type="date" name="visit_date" id="m-visit-date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
      </div>

      <div class="field">
        <label for="m-duration">Service Duration</label>
        <select name="duration" id="m-duration">
          <option value="Full Day (8 Hours)">Full Day (8 Hours) — Included</option>
          <option value="Half Day (4 Hours)">Half Day (4 Hours)</option>
          <option value="Multi-Sight City Tour (2 Days)">Multi-Sight City Tour (2 Days)</option>
        </select>
      </div>

      <div style="margin-top:20px;">
        <?php if (is_logged_in()): ?>
          <a href="guides.php?hire_guide_id=" id="m-proceed-btn" class="search-btn" style="display:block; text-align:center; text-decoration:none; padding:12px;">
            Proceed to Payment &rarr;
          </a>
        <?php else: ?>
          <a href="signin.php" id="m-signin-btn" class="search-btn" style="display:block; text-align:center; text-decoration:none; padding:12px;">
            Sign in to Book Guide &rarr;
          </a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/footer_full.php'; ?>

<script>
function openGuideBookingModal(guideId, guideName, guideFee, attractionName, attractionId) {
  const gIdEl = document.getElementById('m-guide-id');
  const aIdEl = document.getElementById('m-attraction-id');
  const gNameEl = document.getElementById('m-guide-name');
  const gFeeEl = document.getElementById('m-guide-fee-display');
  const proceedBtn = document.getElementById('m-proceed-btn');
  const signinBtn = document.getElementById('m-signin-btn');

  if (gIdEl) gIdEl.value = guideId;
  if (aIdEl) aIdEl.value = attractionId;
  if (gNameEl) gNameEl.innerText = 'Hire ' + guideName;
  if (gFeeEl) gFeeEl.innerText = 'Rs ' + Number(guideFee).toLocaleString();
  if (proceedBtn) {
    proceedBtn.href = 'guides.php?selected_guide_id=' + guideId + '&attraction_id=' + attractionId;
  }
  if (signinBtn) {
    signinBtn.href = 'signin.php?redirect=' + encodeURIComponent('guides.php?selected_guide_id=' + guideId + '&attraction_id=' + attractionId);
  }
  
  const modal = document.getElementById('guideModal');
  if (modal) modal.classList.add('active');
}

function closeGuideModal() {
  document.getElementById('guideModal').classList.remove('active');
}

// Leaflet Map Pin (OpenStreetMap)
document.addEventListener("DOMContentLoaded", function() {
  const mapEl = document.getElementById("single-attraction-map");
  if (!mapEl || typeof L === "undefined") return;

  const lat = <?= (float)($attraction['latitude'] ?: 33.7294) ?>;
  const lng = <?= (float)($attraction['longitude'] ?: 73.0372) ?>;
  const name = <?= json_encode($attraction['name']) ?>;
  const city = <?= json_encode($attraction['city']) ?>;

  const map = L.map("single-attraction-map").setView([lat, lng], 14);

  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
  }).addTo(map);

  const marker = L.marker([lat, lng]).addTo(map);
  marker.bindPopup(`<strong>${name}</strong><br><span style="font-size:12px;color:#64748b;">📍 ${city}</span>`).openPopup();
});
</script>

</body>
</html>
