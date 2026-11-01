/**
 * FixMyCity - Shared front-end JS
 * Handles: Leaflet location picker, image preview, OTP resend timer,
 * generic AJAX status-update helper used by officer/admin panels.
 */

/* ---------------------------------------------------------
   Leaflet map picker used on submit_complaint.php
   Call initLocationPicker('complaintMap', latInputId, lngInputId, addrInputId)
--------------------------------------------------------- */
function initLocationPicker(mapElementId, latInputId, lngInputId, addrInputId, defaultLat = 21.1702, defaultLng = 72.8311) {
  const mapEl = document.getElementById(mapElementId);
  if (!mapEl) return null;
  if (typeof L === 'undefined') {
    mapEl.innerHTML = '<div class="alert alert-warning m-2">Map library could not load. Check your internet connection, then refresh this page.</div>';
    return null;
  }

  const map = L.map(mapElementId).setView([defaultLat, defaultLng], 13);
  const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    maxZoom: 19,
    crossOrigin: true
  }).addTo(map);
  tiles.on('tileerror', () => {
    if (!mapEl.dataset.tileWarning) {
      mapEl.dataset.tileWarning = '1';
      const warning = document.createElement('div');
      warning.className = 'alert alert-warning mt-2';
      warning.textContent = 'Map tiles are not loading. Check internet access, firewall, or browser extensions.';
      mapEl.insertAdjacentElement('afterend', warning);
    }
  });
  setTimeout(() => map.invalidateSize(), 150);

  let marker = null;

  function setMarker(lat, lng) {
    if (marker) map.removeLayer(marker);
    marker = L.marker([lat, lng], { draggable: true }).addTo(map);
    document.getElementById(latInputId).value = lat.toFixed(7);
    document.getElementById(lngInputId).value = lng.toFixed(7);
    reverseGeocode(lat, lng, addrInputId);

    marker.on('dragend', function (e) {
      const pos = marker.getLatLng();
      document.getElementById(latInputId).value = pos.lat.toFixed(7);
      document.getElementById(lngInputId).value = pos.lng.toFixed(7);
      reverseGeocode(pos.lat, pos.lng, addrInputId);
    });
  }

  map.on('click', function (e) {
    setMarker(e.latlng.lat, e.latlng.lng);
  });

  // Try to auto-locate the citizen (falls back silently if denied)
  if (navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        map.setView([pos.coords.latitude, pos.coords.longitude], 15);
        setMarker(pos.coords.latitude, pos.coords.longitude);
      },
      () => { /* user denied - they can just click the map */ }
    );
  }

  setTimeout(() => map.invalidateSize(), 150);
  return { map, setMarker };
}

/** Reverse-geocode via OpenStreetMap Nominatim (free, no key) */
function reverseGeocode(lat, lng, addrInputId) {
  const el = document.getElementById(addrInputId);
  if (!el) return;
  fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}`, {
    headers: { 'Accept': 'application/json' }
  })
    .then((r) => { if (!r.ok) throw new Error(`Geocoding HTTP ${r.status}`); return r.json(); })
    .then((data) => {
      if (data && data.display_name) el.value = data.display_name;
    })
    .catch(() => {
      // Address lookup is optional; latitude/longitude still remain saved.
      if (el && !el.value) el.placeholder = 'Address lookup unavailable; enter address manually';
    });
}

/* ---------------------------------------------------------
   Read-only map showing a single complaint location (track page)
--------------------------------------------------------- */
function showSingleLocation(mapElementId, lat, lng, label = 'Complaint location') {
  const mapEl = document.getElementById(mapElementId);
  if (!mapEl) return;
  if (typeof L === 'undefined') {
    mapEl.innerHTML = '<div class="alert alert-warning m-2">Map library could not load. Check your internet connection, then refresh this page.</div>';
    return;
  }
  if (!Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng)) || (Number(lat) === 0 && Number(lng) === 0)) {
    mapEl.innerHTML = '<div class="alert alert-secondary m-2">No valid complaint location was saved.</div>';
    return;
  }
  const map = L.map(mapElementId).setView([lat, lng], 16);
  const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    maxZoom: 19,
    crossOrigin: true
  }).addTo(map);
  tiles.on('tileerror', () => {
    if (!mapEl.dataset.tileWarning) {
      mapEl.dataset.tileWarning = '1';
      const warning = document.createElement('div');
      warning.className = 'alert alert-warning mt-2';
      warning.textContent = 'Map tiles are not loading. Check internet access, firewall, or browser extensions.';
      mapEl.insertAdjacentElement('afterend', warning);
    }
  });
  L.marker([lat, lng]).addTo(map).bindPopup(label).openPopup();
  setTimeout(() => map.invalidateSize(), 150);
}

/* ---------------------------------------------------------
   Image upload preview (used on submit_complaint.php and resolution upload)
--------------------------------------------------------- */
function bindImagePreview(inputId, previewBoxId) {
  const input = document.getElementById(inputId);
  const box = document.getElementById(previewBoxId);
  if (!input || !box) return;
  input.addEventListener('change', function () {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (e) => {
      box.innerHTML = `<img src="${e.target.result}" alt="preview">`;
    };
    reader.readAsDataURL(file);
  });
}

/* ---------------------------------------------------------
   OTP resend countdown timer (register / verify_otp pages)
--------------------------------------------------------- */
function startOtpTimer(buttonId, seconds = 60) {
  const btn = document.getElementById(buttonId);
  if (!btn) return;
  let remaining = seconds;
  btn.disabled = true;
  const original = btn.dataset.label || 'Resend OTP';
  const tick = setInterval(() => {
    remaining--;
    btn.textContent = `Resend OTP in ${remaining}s`;
    if (remaining <= 0) {
      clearInterval(tick);
      btn.disabled = false;
      btn.textContent = original;
    }
  }, 1000);
}

/* ---------------------------------------------------------
   Generic AJAX status update (officer/admin complaint actions)
   Posts to api/update_status.php and reloads on success.
--------------------------------------------------------- */
function submitStatusUpdate(formEl) {
  const formData = new FormData(formEl);
  fetch(formEl.action, { method: 'POST', body: formData })
    .then((r) => r.json())
    .then((res) => {
      if (res.success) {
        window.location.reload();
      } else {
        alert(res.message || 'Something went wrong.');
      }
    })
    .catch(() => alert('Network error — please try again.'));
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.ajax-status-form').forEach((form) => {
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      submitStatusUpdate(form);
    });
  });

  // Auto-format OTP inputs to numbers only
  document.querySelectorAll('.otp-input').forEach((el) => {
    el.addEventListener('input', () => {
      el.value = el.value.replace(/[^0-9]/g, '').slice(0, 6);
    });
  });
});
