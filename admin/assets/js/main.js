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

  const map = L.map(mapElementId).setView([defaultLat, defaultLng], 13);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: 19
  }).addTo(map);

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
  fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`)
    .then((r) => r.json())
    .then((data) => {
      if (data && data.display_name) el.value = data.display_name;
    })
    .catch(() => { /* non-critical, ignore */ });
}

/* ---------------------------------------------------------
   Read-only map showing a single complaint location (track page)
--------------------------------------------------------- */
function showSingleLocation(mapElementId, lat, lng, label = 'Complaint location') {
  const mapEl = document.getElementById(mapElementId);
  if (!mapEl) return;
  const map = L.map(mapElementId).setView([lat, lng], 16);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: 19
  }).addTo(map);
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
