/**
 * Shared Live Location Sharing helper for Ticket Chat across User, Manager, and Admin portals.
 */
document.addEventListener('DOMContentLoaded', function () {
    var locBtn = document.getElementById('share_location_btn');
    var locLatInput = document.getElementById('location_lat');
    var locLngInput = document.getElementById('location_lng');
    var locPreview = document.getElementById('location_preview_container');
    var locCoordsText = document.getElementById('location_preview_coords');
    var removeLocBtn = document.getElementById('remove_location_btn');
    var msgInput = document.getElementById('chat_message_input');

    function syncMsgRequired() {
        if (!msgInput) return;
        var hasImg = document.getElementById('image_base64') && document.getElementById('image_base64').value !== '';
        var hasPdf = document.getElementById('pdf_base64') && document.getElementById('pdf_base64').value !== '';
        var hasLoc = locLatInput && locLatInput.value !== '' && locLngInput && locLngInput.value !== '';
        msgInput.required = !(hasImg || hasPdf || hasLoc || msgInput.value.trim() !== '');
    }

    if (locBtn && locLatInput && locLngInput) {
        locBtn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                alert('Geolocation is not supported by your browser.');
                return;
            }
            var origHtml = locBtn.innerHTML;
            locBtn.disabled = true;
            locBtn.innerHTML = '<i class="ri-loader-4-line fs-16"></i> <span>Locating...</span>';
            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    var lat = pos.coords.latitude.toFixed(6);
                    var lng = pos.coords.longitude.toFixed(6);
                    locLatInput.value = lat;
                    locLngInput.value = lng;
                    if (locCoordsText) locCoordsText.textContent = lat + ', ' + lng;
                    if (locPreview) locPreview.style.display = 'flex';
                    locBtn.disabled = false;
                    locBtn.innerHTML = origHtml;
                    syncMsgRequired();
                },
                function (err) {
                    locBtn.disabled = false;
                    locBtn.innerHTML = origHtml;
                    alert('Unable to get live location: ' + (err.message || 'Permission denied'));
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        });
    }

    if (removeLocBtn && locLatInput && locLngInput) {
        removeLocBtn.addEventListener('click', function () {
            locLatInput.value = '';
            locLngInput.value = '';
            if (locPreview) locPreview.style.display = 'none';
            syncMsgRequired();
        });
    }
});
