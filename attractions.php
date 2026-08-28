<?php
/**
 * attractions.php
 * Tourist Attractions explorer with City, Category, and Price filters.
 */

require_once __DIR__ . '/config.php';

// Filter parameters
$search_query   = trim($_GET['search'] ?? '');
$city_filter    = trim($_GET['city'] ?? '');
$cat_filter     = trim($_GET['category'] ?? 'All');
$max_price      = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;

// Query builder
$sql = 'SELECT * FROM attractions WHERE status = "active"';
$params = [];

if ($search_query !== '') {
    $sql .= ' AND (name LIKE :q1 OR description LIKE :q2 OR location LIKE :q3)';
    $like = '%' . $search_query . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
    $params['q3'] = $like;
}

if ($city_filter !== '' && $city_filter !== 'All') {
    $sql .= ' AND city = :city';
    $params['city'] = $city_filter;
}

if ($cat_filter !== '' && $cat_filter !== 'All') {
    $sql .= ' AND category = :cat';
    $params['cat'] = $cat_filter;
}

if ($max_price !== null) {
    $sql .= ' AND entry_price <= :price';
    $params['price'] = $max_price;
}

$sql .= ' ORDER BY city ASC, name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$attractions = $stmt->fetchAll();

// Distinct categories and cities for filters
$categories = ['All', 'Historical', 'Nature', 'Adventure', 'Religious', 'Cultural', 'Entertainment'];
$citiesList = ['All', 'Islamabad', 'Lahore', 'Karachi', 'Hunza', 'Skardu', 'Murree', 'Swat', 'Multan', 'Peshawar', 'Nathia Gali'];

$full_nav = false;
$page_title = 'Tourist Attractions & Landmarks — Wayfare';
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
  #attractions-map {
    height: 380px;
    width: 100%;
    border-radius: 16px;
    margin-bottom: 28px;
    border: 1px solid #cbd5e1;
    box-shadow: 0 4px 15px rgba(0,0,0,0.06);
    z-index: 1;
  }
  .leaflet-popup-content-wrapper {
    border-radius: 12px;
    padding: 0;
    overflow: hidden;
  }
  .leaflet-popup-content {
    margin: 0;
    line-height: 1.4;
  }
  .map-popup-card {
    width: 220px;
  }
  .map-popup-card img {
    width: 100%;
    height: 110px;
    object-fit: cover;
    display: block;
  }
  .map-popup-body {
    padding: 10px 12px;
  }
  .map-popup-body h4 {
    margin: 0 0 4px 0;
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
  }
  .map-popup-btn {
    display: block;
    text-align: center;
    background: #10b981;
    color: #fff !important;
    font-weight: 700;
    font-size: 11.5px;
    padding: 6px 10px;
    border-radius: 6px;
    margin-top: 8px;
    text-decoration: none;
  }
  .attraction-card {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 0;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
  }
  .attraction-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 30px rgba(0,0,0,0.1);
  }
  .attraction-img-wrap {
    position: relative;
    height: 190px;
    background: #1e293b;
    overflow: hidden;
  }
  .attraction-img-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.3s ease;
  }
  .attraction-card:hover .attraction-img-wrap img {
    transform: scale(1.05);
  }
  .attraction-badge-city {
    position: absolute;
    top: 12px;
    left: 12px;
    background: rgba(15, 23, 42, 0.85);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
    backdrop-filter: blur(4px);
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  .attraction-badge-cat {
    position: absolute;
    top: 12px;
    right: 12px;
    background: var(--primary);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
    text-transform: uppercase;
  }
  .attraction-body {
    padding: 20px;
    display: flex;
    flex-direction: column;
    flex-grow: 1;
  }
  .attraction-title {
    font-family: 'Big Shoulders Display', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: var(--dark);
    margin: 0 0 6px 0;
    line-height: 1.2;
  }
  .attraction-loc {
    font-size: 12.5px;
    color: var(--gray);
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 4px;
  }
  .attraction-desc {
    font-size: 13.5px;
    line-height: 1.5;
    color: #475569;
    margin-bottom: 16px;
    flex-grow: 1;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .attraction-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 14px;
    border-top: 1px solid #f1f5f9;
  }
  .filter-pill-scroll {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 6px;
    margin-bottom: 20px;
  }
  .filter-pill {
    padding: 6px 14px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.15s ease;
  }
  .filter-pill.active, .filter-pill:hover {
    background: var(--dark);
    color: #fff;
    border-color: var(--dark);
  }
</style>
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<section class="section" style="padding-top: 30px;">
  <div class="section-head">
    <p class="eyebrow">Discover Pakistan</p>
    <h2>Tourist Attractions &amp; Sights</h2>
    <p class="results-summary">Explore iconic landmarks, cultural treasures, and natural wonders across Pakistan with certified local guides.</p>
  </div>

  <!-- SEARCH & FILTER FORM -->
  <div class="card" style="margin-bottom: 24px; padding: 18px 20px;">
    <form method="get" action="attractions.php" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) auto auto; gap: 12px; align-items: end;">
      <div class="field" style="margin:0;">
        <label for="att-search">Keyword</label>
        <input type="text" name="search" id="att-search" placeholder="Search landmark, mosque, fort..." value="<?= h($search_query) ?>">
      </div>

      <div class="field" style="margin:0;">
        <label for="att-city">City / Region</label>
        <select name="city" id="att-city">
          <?php foreach ($citiesList as $c): ?>
            <option value="<?= $c === 'All' ? '' : h($c) ?>" <?= ($city_filter === $c || ($c === 'All' && $city_filter === '')) ? 'selected' : '' ?>>
              <?= h($c) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" style="margin:0;">
        <label for="att-cat">Category</label>
        <select name="category" id="att-cat">
          <?php foreach ($categories as $cat): ?>
            <option value="<?= h($cat) ?>" <?= $cat_filter === $cat ? 'selected' : '' ?>>
              <?= h($cat) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <button type="submit" class="search-btn" style="height:44px; padding:0 24px;">Filter</button>

      <?php if ($search_query !== '' || $city_filter !== '' || $cat_filter !== 'All'): ?>
        <a href="attractions.php" class="btn" style="height:44px; background:#64748b; display:inline-flex; align-items:center; justify-content:center;">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <!-- CATEGORY PILLS QUICK BAR -->
  <div class="filter-pill-scroll">
    <?php foreach ($categories as $cat): 
      $isActive = ($cat_filter === $cat);
      $urlParams = $_GET;
      $urlParams['category'] = $cat;
    ?>
      <a href="attractions.php?<?= http_build_query($urlParams) ?>" class="filter-pill <?= $isActive ? 'active' : '' ?>">
        <?= h($cat) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- INTERACTIVE LEAFLET OPENSTREETMAP (PART 20) -->
  <?php if (!empty($attractions)): ?>
    <div style="margin-bottom: 24px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
        <span style="font-weight:700; font-size:14px; color:var(--dark);">🗺️ Interactive Landmarks Map</span>
        <span style="font-size:12px; color:var(--gray);">Showing <?= count($attractions) ?> sight locations &bull; OpenStreetMap</span>
      </div>
      <div id="attractions-map"></div>
    </div>
  <?php endif; ?>

  <!-- ATTRACTIONS GRID -->
  <?php if (!empty($attractions)): ?>
    <div class="grid-3">
      <?php foreach ($attractions as $att): 
        $img = !empty($att['image']) ? h($att['image']) : 'images.jpg';
        $feeText = ((float)$att['entry_price'] > 0) ? 'Rs ' . number_format($att['entry_price']) : 'Free Entry';
      ?>
        <div class="card attraction-card">
          <div class="attraction-img-wrap">
            <img src="<?= $img ?>" alt="<?= h($att['name']) ?>" onerror="this.src='images.jpg'">
            <span class="attraction-badge-city"><?= h($att['city']) ?></span>
            <span class="attraction-badge-cat"><?= h($att['category']) ?></span>
          </div>

          <div class="attraction-body">
            <h3 class="attraction-title"><?= h($att['name']) ?></h3>
            <div class="attraction-loc">
              📍 <?= h($att['location'] ?: $att['city'] . ', ' . $att['province']) ?>
            </div>
            <p class="attraction-desc"><?= h($att['description']) ?></p>

            <div style="font-size:12px; color:#64748b; margin-bottom:12px; display:flex; justify-content:space-between;">
              <span>🕒 <?= h($att['opening_time']) ?> - <?= h($att['closing_time']) ?></span>
              <strong style="color:var(--dark); font-size:13px;"><?= $feeText ?></strong>
            </div>

            <div class="attraction-footer">
              <a href="attraction-details.php?id=<?= (int)$att['id'] ?>" class="btn" style="width:100%; text-align:center; padding:10px 14px; font-size:13px;">
                View Details &amp; Hire Guide &rarr;
              </a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="card" style="text-align:center; padding:60px 20px;">
      <h3 style="margin-bottom:8px;">No attractions found</h3>
      <p style="color:var(--gray);">We could not find any sights matching your filter criteria. Try resetting your search or exploring another city.</p>
      <a href="attractions.php" class="btn" style="margin-top:16px;">View All Attractions</a>
    </div>
  <?php endif; ?>

</section>

<?php include __DIR__ . '/includes/footer_full.php'; ?>

<script>
document.addEventListener("DOMContentLoaded", function() {
  const mapEl = document.getElementById("attractions-map");
  if (!mapEl || typeof L === "undefined") return;

  const map = L.map("attractions-map").setView([31.5, 73.5], 6);

  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
  }).addTo(map);

  const markers = [];
  const attractionsData = <?= json_encode(array_map(function($a) {
    return [
      'id'    => (int)$a['id'],
      'name'  => $a['name'],
      'city'  => $a['city'],
      'image' => !empty($a['image']) ? $a['image'] : 'images.jpg',
      'fee'   => ((float)$a['entry_price'] > 0) ? 'Rs ' . number_format($a['entry_price']) : 'Free Entry',
      'lat'   => (float)($a['latitude'] ?: 33.7294),
      'lng'   => (float)($a['longitude'] ?: 73.0372),
    ];
  }, $attractions)) ?>;

  attractionsData.forEach(att => {
    if (att.lat && att.lng) {
      const popupHtml = `
        <div class="map-popup-card">
          <img src="${att.image}" alt="${att.name}" onerror="this.src='images.jpg'">
          <div class="map-popup-body">
            <h4>${att.name}</h4>
            <div style="font-size:11.5px;color:#64748b;">📍 ${att.city} &bull; <strong style="color:#0f172a;">${att.fee}</strong></div>
            <a href="attraction-details.php?id=${att.id}" class="map-popup-btn">View Details &amp; Guides &rarr;</a>
          </div>
        </div>
      `;
      const m = L.marker([att.lat, att.lng]).addTo(map).bindPopup(popupHtml);
      markers.push(m);
    }
  });

  if (markers.length > 0) {
    const group = new L.featureGroup(markers);
    map.fitBounds(group.getBounds().pad(0.12));
  }
});
</script>

</body>
</html>
