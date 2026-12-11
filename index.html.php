<?php
// PHP Server Configuration & Page Title
$appTitle = "Live Multi-User GPS Tracker";
$defaultLat = 6.9271; // Colombo Latitude
$defaultLng = 79.8612; // Colombo Longitude
?>
<!DOCTYPE html>
<html lang="si">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($appTitle); ?></title>
    
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: system-ui, -apple-system, sans-serif; }
        body { display: flex; flex-direction: column; height: 100vh; background: #f4f6f9; }
        
        /* Top Control Bar */
        .header {
            background: #1e293b;
            color: white;
            padding: 12px 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            z-index: 1000;
        }
        .header h2 { font-size: 1.1rem; }
        .controls { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        
        input[type="text"] {
            padding: 8px 12px;
            border-radius: 6px;
            border: none;
            outline: none;
            font-size: 0.9rem;
        }
        button {
            padding: 8px 15px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.9rem;
            transition: 0.2s;
        }
        #startBtn { background: #10b981; color: white; }
        #startBtn:hover { background: #059669; }
        #stopBtn { background: #ef4444; color: white; display: none; }
        #stopBtn:hover { background: #dc2626; }
        
        .status { font-size: 0.85rem; color: #cbd5e1; }
        
        /* Map Container */
        #map { flex-grow: 1; width: 100%; z-index: 1; }
        
        /* Custom Marker Label */
        .user-label {
            background: #1e293b;
            color: #fff;
            border: none;
            border-radius: 4px;
            padding: 2px 6px;
            font-weight: bold;
            font-size: 12px;
        }
    </style>
</head>
<body>

    <div class="header">
        <div>
            <h2>📍 <?php echo htmlspecialchars($appTitle); ?></h2>
            <span class="status" id="statusText">තත්ත්වය: සම්බන්ධ වී නැත (Viewing Mode)</span>
        </div>
        <div class="controls">
            <input type="text" id="userName" placeholder="ඔබේ නම ඇතුළත් කරන්න..." required>
            <button id="startBtn" onclick="startTracking()">Share My Location</button>
            <button id="stopBtn" onclick="stopTracking()">Stop Sharing</button>
        </div>
    </div>

    <div id="map"></div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <!-- Firebase App & Realtime Database SDK (Compat Version for easy HTML/PHP integration) -->
    <script src="https://www.gstatic.com/firebasejs/10.8.0/firebase-app-compat.js"></script>
    <script src="https://www.gstatic.com/firebasejs/10.8.0/firebase-database-compat.js"></script>

    <script>
        // ==========================================
        // 1. ඔබේ FIREBASE CONFIG දත්ත මෙතැනට දමන්න
        // ==========================================
        const firebaseConfig = {
            apiKey: "AIzaSyBA09i4U-cc74bURV0XVHCu76xRuqcqY_M",
            authDomain: "live-tracking-73b40.firebaseapp.com",
            databaseURL: "https://live-tracking-73b40-default-rtdb.asia-southeast1.firebasedatabase.app",
            projectId: "live-tracking-73b40",
            storageBucket: "live-tracking-73b40.firebasestorage.app",
            messagingSenderId: "961150905501",
            appId: "1:961150905501:web:67421077af00d6b6fcb874"
        };

        // Firebase ආරම්භ කිරීම
        firebase.initializeApp(firebaseConfig);
        const database = firebase.database();
        const locationsRef = database.ref('live_locations');

        // ==========================================
        // 2. LEAFLET MAP එක සකස් කිරීම
        // ==========================================
        const map = L.map('map').setView([<?php echo $defaultLat; ?>, <?php echo $defaultLng; ?>], 12);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '© OpenStreetMap'
        }).addTo(map);

        // සියලුම පරිශීලකයින්ගේ Markers ගබඩා කර තබා ගැනීමට
        const userMarkers = {};
        let watchId = null;
        let currentUserId = null;

        // ==========================================
        // 3. LIVE LOCATIONS සිතියමේ පෙන්වීම (Real-time Listener)
        // ==========================================
        locationsRef.on('value', (snapshot) => {
            const users = snapshot.val();
            
            // Database එකේ නොමැති (Stop කළ) අයගේ Markers ඉවත් කිරීම
            for (let id in userMarkers) {
                if (!users || !users[id]) {
                    map.removeLayer(userMarkers[id]);
                    delete userMarkers[id];
                }
            }

            if (!users) return;

            // සිටින සියලු දෙනාගේම Markers Update කිරීම
            Object.keys(users).forEach((userId) => {
                const user = users[userId];
                const latLng = [user.lat, user.lng];
                const timeString = new Date(user.timestamp).toLocaleTimeString();

                if (userMarkers[userId]) {
                    // දැනටමත් Marker එකක් ඇත්නම් එය නව ස්ථානයට චලනය කිරීම
                    userMarkers[userId].setLatLng(latLng);
                    userMarkers[userId].setPopupContent(`<b>${user.name}</b><br>අවසන් යාවත්කාලීනය: ${timeString}`);
                } else {
                    // අලුත් පරිශීලකයෙකු නම් අලුත් Marker එකක් සෑදීම
                    const marker = L.marker(latLng).addTo(map);
                    marker.bindTooltip(user.name, { permanent: true, direction: 'top', className: 'user-label', offset: [0, -10] });
                    marker.bindPopup(`<b>${user.name}</b><br>අවසන් යාවත්කාලීනය: ${timeString}`);
                    userMarkers[userId] = marker;
                }
            });
        });

        // ==========================================
        // 4. පරිශීලකයාගේ LOCATION එක යැවීම (Tracking Mode)
        // ==========================================
        function startTracking() {
            const nameInput = document.getElementById('userName').value.trim();
            if (!nameInput) {
                alert("කරුණාකර පළමුව ඔබේ නම ඇතුළත් කරන්න!");
                return;
            }

            if (!("geolocation" in navigator)) {
                alert("ඔබේ Browser එක මගින් GPS Location සඳහා සහය නොදක්වයි.");
                return;
            }

            // අද්විතීය User ID එකක් සෑදීම
            currentUserId = nameInput.toLowerCase().replace(/[^a-z0-9]/g, '_') + '_' + Math.floor(Math.random() * 1000);

            document.getElementById('statusText').innerText = "තත්ත්වය: GPS සම්බන්ධ වෙමින් පවතී...";
            document.getElementById('startBtn').style.display = 'none';
            document.getElementById('stopBtn').style.display = 'inline-block';
            document.getElementById('userName').disabled = true;

            // Browser tab එක වැසුවහොත් ස්වයංක්‍රීයව Firebase එකෙන් දත්ත මැකීමට
            locationsRef.child(currentUserId).onDisconnect().remove();

            // GPS පිහිටීම නිරන්තරයෙන් ලබා ගැනීම
            watchId = navigator.geolocation.watchPosition(
                (position) => {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;

                    // Firebase වෙත දත්ත යැවීම
                    locationsRef.child(currentUserId).set({
                        name: nameInput,
                        lat: lat,
                        lng: lng,
                        timestamp: Date.now()
                    });

                    document.getElementById('statusText').innerText = `තත්ත්වය: සජීවීව බෙදා ගනිමින් (${lat.toFixed(4)}, ${lng.toFixed(4)})`;
                    
                    // පළමු වරට තමන්ගේ ස්ථානයට සිතියම Zoom කිරීම
                    if (Object.keys(userMarkers).length === 1) {
                        map.setView([lat, lng], 15);
                    }
                },
                (error) => {
                    console.error("GPS Error:", error);
                    document.getElementById('statusText').innerText = "දෝෂයක්: Location අවසරය ලබා දී නැත.";
                },
                {
                    enableHighAccuracy: true,
                    maximumAge: 0,
                    timeout: 10000
                }
            );
        }

        function stopTracking() {
            if (watchId !== null) {
                navigator.geolocation.clearWatch(watchId);
                watchId = null;
            }
            if (currentUserId) {
                locationsRef.child(currentUserId).remove();
                currentUserId = null;
            }
            document.getElementById('statusText').innerText = "තත්ත්වය: නතර කර ඇත";
            document.getElementById('startBtn').style.display = 'inline-block';
            document.getElementById('stopBtn').style.display = 'none';
            document.getElementById('userName').disabled = false;
        }
    </script>
</body>
</html>