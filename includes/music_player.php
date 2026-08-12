<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
</head>
<body style="margin:0">
<audio id="bg-music" loop preload="auto">
  <source src="/HeThongChamSocCaKoi/assets/music/koi_theme.mp3" type="audio/mpeg">
</audio>
<script>
  const music = document.getElementById('bg-music');
  const KEY_ENABLED = 'musicEnabled';
  const KEY_TIME = 'musicTime';
  const KEY_VOLUME = 'musicVolume';
  let shouldPlay = localStorage.getItem(KEY_ENABLED) === 'true';
  let restored = false;
  let lastSavedAt = 0;

  music.volume = Math.min(1, Math.max(0, Number(localStorage.getItem(KEY_VOLUME) || 0.2)));

  function saveTime(force = false) {
      const now = Date.now();
      if (!force && now - lastSavedAt < 700) return;
      lastSavedAt = now;
      if (Number.isFinite(music.currentTime)) {
          localStorage.setItem(KEY_TIME, String(music.currentTime));
      }
  }

  function restoreTime() {
      if (restored) return;
      const savedTime = Number(localStorage.getItem(KEY_TIME) || 0);
      if (Number.isFinite(savedTime) && savedTime > 0) {
          try {
              music.currentTime = music.duration && Number.isFinite(music.duration)
                  ? savedTime % music.duration
                  : savedTime;
          } catch (e) {}
      }
      restored = true;
  }

  function playIfNeeded() {
      if (!shouldPlay) {
          music.pause();
          return;
      }
      restoreTime();
      music.play().catch(() => {});
  }

  music.addEventListener('loadedmetadata', () => {
      restoreTime();
      playIfNeeded();
  });
  music.addEventListener('canplay', playIfNeeded);
  music.addEventListener('timeupdate', () => saveTime(false));
  window.addEventListener('pagehide', () => saveTime(true));
  window.addEventListener('beforeunload', () => saveTime(true));
  document.addEventListener('visibilitychange', () => {
      if (document.hidden) saveTime(true);
  });

  window.addEventListener('message', (e) => {
      if (e.data === 'playMusic' || e.data === 'syncMusic') {
          shouldPlay = localStorage.getItem(KEY_ENABLED) === 'true';
          playIfNeeded();
      } else if (e.data === 'pauseMusic') {
          shouldPlay = false;
          saveTime(true);
          music.pause();
          localStorage.setItem(KEY_ENABLED, 'false');
      }
  });

  playIfNeeded();
</script>
</body>
</html>
