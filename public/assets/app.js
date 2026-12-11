(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  function bildir(m, hata) {
    const d = document.createElement('div'); d.className = 'kayit-ok' + (hata ? ' hata' : ''); d.textContent = m;
    document.body.appendChild(d); setTimeout(() => d.remove(), hata ? 4000 : 1500);
  }

  // Açılır menüler (üst acil numaralar, üst profil menüsü ve mobil menü): dışarı tıklanınca veya diğeri açılınca kapat
  document.addEventListener('click', ev => {
    $$('details.acil-menu[open], details.kim-menu[open], details.daha[open]').forEach(d => { if (!d.contains(ev.target)) d.open = false; });
  });
  document.addEventListener('keydown', ev => {
    if (ev.key === 'Escape') $$('details.acil-menu[open], details.kim-menu[open], details.daha[open]').forEach(d => { d.open = false; });
  });

  // KM, LT ve TL alanlarında harf/yazı girişini engelle ve anlık uyar
  function sayiUyar(inp) {
    const kutu = inp.closest('label') || inp.parentElement;
    if (!kutu) return;
    inp.classList.add('hatali-giris');
    let uy = kutu.querySelector('.harf-uyari');
    if (!uy) {
      uy = document.createElement('small');
      uy.className = 'harf-uyari';
      uy.textContent = '⚠️ Bu alana harf veya yazı girilemez, sadece rakam yazın!';
      kutu.appendChild(uy);
    }
    clearTimeout(inp._uyZaman);
    inp._uyZaman = setTimeout(() => { inp.classList.remove('hatali-giris'); if (uy) uy.remove(); }, 2600);
  }
  document.addEventListener('keydown', ev => {
    const inp = ev.target;
    if (!inp || !inp.dataset || !inp.dataset.sayi || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    if (ev.key.length !== 1) return;
    const ondalik = inp.dataset.sayi === 'ondalik';
    const izin = ondalik ? /^[\d.,]$/ : /^[\d.]$/;
    if (!izin.test(ev.key)) { ev.preventDefault(); sayiUyar(inp); }
  });
  document.addEventListener('input', ev => {
    const inp = ev.target;
    if (!inp || !inp.dataset || !inp.dataset.sayi) return;
    const ondalik = inp.dataset.sayi === 'ondalik';
    const temiz = inp.value.replace(ondalik ? /[^\d.,]/g : /[^\d.]/g, '');
    if (temiz !== inp.value) { inp.value = temiz; sayiUyar(inp); }
  });

  // Canlı Sistem Log Kayıtları (5 sn'de bir yeni kayıtları en üste ekler)
  const logKutu = $('#logListe');
  if (logKutu) {
    let sonId = +logKutu.dataset.son || 0;
    const satirlar = $('#logSatirlar');
    const escLog = s => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    setInterval(async () => {
      if (document.hidden || !satirlar) return;
      try {
        const r = await fetch(logKutu.dataset.api + '&son=' + sonId, { credentials: 'same-origin', cache: 'no-store' });
        if (!r.ok) return;
        const j = await r.json();
        if (!j.kayitlar || !j.kayitlar.length) return;
        const bos = $('#logBos'); if (bos) bos.remove();
        sonId = Math.max(sonId, ...j.kayitlar.map(x => +x.id));
        const html = j.kayitlar.map(x => `<div class="log-satir lr-${escLog(x.renk)} yeni-log" data-id="${+x.id}">`
          + `<span class="log-ik">${escLog(x.ikon)}</span>`
          + `<div class="log-govde"><div class="log-kim"><b>${escLog(x.kim)}</b> <small>${escLog(x.unvan)}</small> <span class="log-kat lk-${escLog(x.renk)}">${escLog(x.kategori)}</span></div>`
          + `<div class="log-islem">${escLog(x.islem)}</div></div>`
          + `<time class="log-zaman">${escLog(x.zaman)}</time></div>`).join('');
        satirlar.insertAdjacentHTML('afterbegin', html);
      } catch (e) {}
    }, 5000);
  }

  // Durum ekranı: kimse bir şey yazmıyorsa 30 sn'de bir yenile
  const yen = $('[data-yenile]');
  if (yen) setInterval(() => {
    const a = document.activeElement;
    if (document.hidden || (a && /INPUT|SELECT|TEXTAREA/.test(a.tagName)) || $('details[open]')) return;
    location.reload();
  }, (+yen.dataset.yenile || 30) * 1000);

  // Arıza: fotoğrafı tarayıcıda küçült (max 1280 px, JPEG %70)
  const foto = $('#fotoAlan');
  if (foto) foto.addEventListener('change', () => {
    const f = foto.files[0]; if (!f) return;
    const img = new Image(), url = URL.createObjectURL(f);
    img.onload = () => {
      const o = Math.min(1, 1280 / Math.max(img.width, img.height));
      const c = document.createElement('canvas'); c.width = Math.round(img.width * o); c.height = Math.round(img.height * o);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      const data = c.toDataURL('image/jpeg', 0.7);
      $('#fotoData').value = data; $('#fotoOn').src = data; $('#fotoOn').hidden = false;
      foto.value = ''; URL.revokeObjectURL(url);
    };
    img.onerror = () => { bildir('Fotoğraf okunamadı, orijinal yüklenecek', true); };
    img.src = url;
  });
  const aracSec = $('#aracSec');
  if (aracSec) aracSec.addEventListener('change', () => { const o = aracSec.selectedOptions[0]; if (o && o.dataset.km > 0) $('#kmAlan').placeholder = 'Son bilinen: ' + o.dataset.km; });
  const arizaForm = $('#arizaForm');
  if (arizaForm) arizaForm.addEventListener('submit', () => { const b = arizaForm.querySelector('button'); b.disabled = true; b.textContent = 'Gönderiliyor…'; });

  // Görev: çıkış KM otomatik, fark göster
  const ga = $('#gorevArac');
  if (ga) {
    const ck = $('#cikisKm'), dk = $('#donusKm'), fark = $('#kmFark');
    const doldur = () => { const o = ga.selectedOptions[0]; if (o && o.value) ck.value = o.dataset.km; hesap(); };
    const hesap = () => {
      const a = parseInt(ck.value.replace(/\D/g, '')) || 0, b = parseInt(dk.value.replace(/\D/g, '')) || 0;
      fark.textContent = b ? (b >= a ? 'Bu görevde ' + (b - a).toLocaleString('tr-TR') + ' km yapılmış.' : '⚠️ Son KM, çıkış KM\'sinden küçük olamaz.') : '';
      // Sistemdeki son KM ile karşılaştır: düşükse engel, yüksekse eksik kayıt uyarısı
      const sel = ga.selectedOptions[0], sonKm = sel && sel.value ? +sel.dataset.km || 0 : 0;
      ck.setCustomValidity('');
      if (sel && sel.value && a < sonKm) { ck.setCustomValidity('Geriye dönük KM girilemez (son KM ' + sonKm.toLocaleString('tr-TR') + ')'); fark.textContent = '⛔ Geriye dönük KM girilemez. Sistemdeki son KM: ' + sonKm.toLocaleString('tr-TR'); }
      else if (sonKm > 0 && a > sonKm) fark.textContent = '⚠️ Sistemdeki son KM ' + sonKm.toLocaleString('tr-TR') + '. Aradaki ' + (a - sonKm).toLocaleString('tr-TR') + ' km kaydı girilmemiş; kaydettiğinizde "eksik kayıt" olarak yöneticilere bildirilecek. ' + fark.textContent;
      // Bakım uyarısı: bakım KM'sine 1.000 km'den az kaldıysa veya bakım tarihine 15 gün kaldıysa
      const o = ga.selectedOptions[0], bu = $('#bakimUyari');
      if (!o || !o.value || !bu) { if (bu) bu.hidden = true; return; }
      const hedef = +o.dataset.bakimkm || 0, km = b || a, msj = [];
      if (hedef && hedef - km <= 1000) msj.push(hedef - km > 0 ? 'Bakıma ' + (hedef - km).toLocaleString('tr-TR') + ' km kaldı.' : 'Bakım KM\'si geçti (' + hedef.toLocaleString('tr-TR') + ' km).');
      if (o.dataset.bakimtarih) { const g = Math.floor((new Date(o.dataset.bakimtarih) - new Date(new Date().toDateString())) / 864e5); if (g <= 15) msj.push(g >= 0 ? 'Bakım tarihine ' + g + ' gün kaldı.' : 'Bakım tarihi geçti.'); }
      bu.hidden = !msj.length;
      if (msj.length) bu.innerHTML = '<b>🔧 BAKIM YAKLAŞIYOR, BAKIMA GİDİNİZ</b>' + msj.join(' ') + '<br>Aracı <b></b> götürün ve <b>Ahmet Bey\'e bilgi verin.</b>';
      if (msj.length) bu.querySelectorAll('b')[1].textContent = o.dataset.servis + "'ne";
    };
    ga.addEventListener('change', doldur); dk.addEventListener('input', hesap); ck.addEventListener('input', hesap); doldur();
  }

  // Nöbet listesi
  const cz = $('#cizelge');
  if (cz) {
    let surum = cz.dataset.surum;
    const benim = $('#benimAd');
    const vurgula = () => {
      let ad = ''; try { ad = localStorage.getItem('ddhBenim') || ''; } catch (e) {}
      if (benim) benim.value = ad;
      $$('td[data-k]', cz).forEach(td => {
        const v = td.dataset.duzenle ? '' : (td.querySelector('.ad') ? td.textContent.trim() : $$('select', td).map(s => s.value).join('/'));
        td.classList.toggle('vurgu', !!ad && v.split('/').includes(ad));
      });
    };
    if (benim) benim.addEventListener('change', () => { try { localStorage.setItem('ddhBenim', benim.value); } catch (e) {} vurgula(); });
    const hucreDeger = td => {
      const s = $$('select', td).map(x => x.value).filter(Boolean);
      if (s.includes('*****')) return '*****';
      return s.join('/');
    };
    const yaz = (td, v) => {
      td.classList.toggle('bos', v === '' || v === '*****');
      const span = td.querySelector('.ad');
      if (span) { if (span.textContent !== v) { span.textContent = v; td.classList.remove('yeni'); void td.offsetWidth; td.classList.add('yeni'); } return; }
      const yz = td.querySelector('.yazdir'); if (yz) yz.textContent = v;
      const sel = $$('select', td); if (sel.includes(document.activeElement)) return;
      const p = v === '*****' ? ['*****'] : v.split('/');
      sel.forEach((s, i) => {
        const x = p[i] || '';
        if (x && !Array.from(s.options).some(o => o.value === x)) s.add(new Option(x, x));
        s.value = x;
      });
    };
    let ozetZaman;
    const ozetYenile = () => {
      clearTimeout(ozetZaman);
      ozetZaman = setTimeout(async () => {
        try {
          const h = await (await fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })).text();
          const dom = new DOMParser().parseFromString(h, 'text/html');
          ['saatOzet', 'nobetSayim'].forEach(id => {
            const yeni = dom.getElementById(id), eski = document.getElementById(id);
            if (yeni && eski) { if (eski.tagName === 'DETAILS') yeni.open = eski.open; eski.replaceWith(yeni); }
          });
        } catch (e) {}
      }, 800);
    };
    if (cz.dataset.duzenle === '1') cz.addEventListener('change', async ev => {
      const td = ev.target.closest('td[data-k]'); if (!td) return;
      const [tarih, sutun] = td.dataset.k.split('|'), deger = hucreDeger(td);
      const fd = new FormData(); fd.append('csrf', cz.dataset.csrf); fd.append('islem', 'hucre'); fd.append('tarih', tarih); fd.append('sutun', sutun); fd.append('deger', deger);
      try {
        const r = await fetch(cz.dataset.post, { method: 'POST', body: fd, credentials: 'same-origin' });
        if (!r.ok) {
          // Sunucu reddettiyse (ör. aynı gün evde bakım nöbeti) nedenini kırmızı göster, kutuyu eski haline getir
          let msj = 'Kaydedilemedi.'; try { msj = (await r.json()).hata || msj; } catch (x) {}
          td.classList.add('cakisma'); bildir(msj, true); setTimeout(() => location.reload(), 2500); return;
        }
        surum = String((await r.json()).surum); td.classList.toggle('bos', deger === '' || deger === '*****'); const yz = td.querySelector('.yazdir'); if (yz) yz.textContent = deger; bildir('Kaydedildi ✓'); vurgula(); ozetYenile();
      } catch (e) { bildir('Kaydedilemedi! İnternet bağlantısını kontrol edin.', true); }
    });
    const yokla = async () => {
      if (document.hidden) return;
      try {
        const r = await fetch(cz.dataset.api + '&v=' + surum, { credentials: 'same-origin', cache: 'no-store' });
        if (!r.ok) return;
        const j = await r.json();
        if (String(j.surum) === surum || !j.hucre) return;
        surum = String(j.surum);
        $$('td[data-k]', cz).forEach(td => yaz(td, j.hucre[td.dataset.k] ?? ''));
        const bi = $('#nobetBilgi'); if (bi) bi.textContent = 'Son güncelleme: Ahmet Yılmaz' + (j.zaman ? ' · ' + j.zaman : '');
        vurgula(); ozetYenile();
      } catch (e) {}
    };
    setInterval(yokla, 10000);
    document.addEventListener('visibilitychange', yokla);
    vurgula();
    const bugun = $('#bugun'); if (bugun && innerWidth < 760 && !location.hash) bugun.scrollIntoView({ block: 'start' });

    // Hücre üzerine gelince araç plakası, birim, saat ve sürücü bilgi kartı
    let kisiler = {}; try { kisiler = JSON.parse(cz.dataset.kisiler || '{}'); } catch (e) {}
    const kart = document.createElement('div');
    kart.className = 'hucre-kart'; kart.hidden = true;
    document.body.appendChild(kart);
    let aktifTd = null;
    const esc = s => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const kartKonumla = td => {
      const r = td.getBoundingClientRect(), kw = kart.offsetWidth || 260, kh = kart.offsetHeight || 110;
      let left = r.left + r.width / 2 - kw / 2;
      left = Math.max(8, Math.min(innerWidth - kw - 8, left));
      let top = r.top - kh - 10;
      const altta = top < 108;
      if (altta) top = r.bottom + 10;
      kart.classList.toggle('altta', altta);
      kart.style.left = Math.round(left) + 'px';
      kart.style.top = Math.round(top) + 'px';
    };
    const kartGoster = td => {
      if (!td || innerWidth < 760) { kart.hidden = true; aktifTd = null; return; }
      const raw = td.querySelector('select') ? hucreDeger(td) : (td.querySelector('.ad') ? td.querySelector('.ad').textContent.trim() : '');
      const plaka = td.dataset.plaka || '', birim = td.dataset.birim || '', saat = td.dataset.saat || '', tarih = td.dataset.tarih || '';
      let kisiHtml = '';
      if (!raw || raw === '*****') {
        kisiHtml = '<div class="hk-bos">Nöbetçi atanmamış (Boş)</div>';
      } else {
        kisiHtml = raw.split('/').filter(Boolean).map(kod => {
          const d = kisiler[kod];
          if (!d) return `<div class="hk-kisi"><b>${esc(kod)}</b></div>`;
          return `<div class="hk-kisi"><b>${esc(d.ad)}</b> <small>(${esc(kod)})</small><span>${esc(d.grup)}${d.tel ? ' · 📞 ' + esc(d.tel) : ''}</span></div>`;
        }).join('');
      }
      kart.innerHTML = `<div class="hk-ust">${plaka ? `<span class="hk-plaka"><i>TR</i>${esc(plaka)}</span>` : '<span class="hk-etiket">BİRİM</span>'}<span class="hk-saat">🕘 ${esc(saat)}</span></div>`
        + `<div class="hk-birim">${esc(birim)}</div>`
        + `<div class="hk-tarih">📅 ${esc(tarih)}${td.classList.contains('bagli') ? ' · <em>Ambulans çizelgesinden</em>' : ''}</div>`
        + `<div class="hk-ayir"></div>${kisiHtml}`;
      kart.hidden = false;
      aktifTd = td;
      kartKonumla(td);
    };
    cz.addEventListener('mouseover', ev => {
      const td = ev.target.closest('td[data-k]');
      if (!td) { kart.hidden = true; aktifTd = null; return; }
      if (td !== aktifTd) kartGoster(td);
    });
    cz.addEventListener('mouseleave', () => { kart.hidden = true; aktifTd = null; });
    cz.addEventListener('mousedown', ev => { if (ev.target.tagName === 'SELECT') kart.hidden = true; });
    cz.addEventListener('change', ev => { const td = ev.target.closest('td[data-k]'); if (td && td === aktifTd) setTimeout(() => kartGoster(td), 30); });
    window.addEventListener('scroll', () => { if (!kart.hidden) { kart.hidden = true; aktifTd = null; } }, { passive: true });
  }
})();

// Nöbet değişim: karşı kişinin nöbetlerini listele
(function () {
  const ks = document.getElementById('karsiSec'), kn = document.getElementById('karsiNobet');
  if (!ks || !kn) return;
  ks.addEventListener('change', () => {
    kn.length = 1;
    const o = ks.selectedOptions[0]; if (!o || !o.dataset.nobet) return;
    const n = JSON.parse(o.dataset.nobet);
    Object.keys(n).forEach(k => kn.add(new Option(n[k], k)));
  });
})();