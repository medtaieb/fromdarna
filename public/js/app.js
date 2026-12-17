/* Cooked by Us · interactions (panier, menu, quantités, interrupteurs, OTP, minuteries, son) */
(() => {
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const fmt = m => (m / 1000).toFixed(3).replace('.', ',') + ' TND';
  const getCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  // Menu mobile (ouverture/fermeture tiroir)
  const shell = document.getElementById('shell');
  $$('[data-menu]').forEach(b => b.addEventListener('click', () => shell?.classList.toggle('open')));
  $$('[data-menu-close]').forEach(el => el.addEventListener('click', () => shell?.classList.remove('open')));
  $$('.side a.sl').forEach(a => a.addEventListener('click', () => shell?.classList.remove('open')));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') shell?.classList.remove('open');
  });

  // ── Panier : Ajout depuis la page restaurant ──
  // Boutons + et - du sélecteur de quantité
  document.addEventListener('click', e => {
    const btnPlus = e.target.closest('.btn-step-plus');
    if (btnPlus) {
      const form = btnPlus.closest('form');
      const input = form?.querySelector('.qty-input');
      const display = form?.querySelector('.qty-display');
      if (input) {
        const val = Math.min(20, (parseInt(input.value) || 1) + 1);
        input.value = val;
        if (display) display.textContent = val;
      }
      return;
    }

    const btnMinus = e.target.closest('.btn-step-minus');
    if (btnMinus) {
      const form = btnMinus.closest('form');
      const input = form?.querySelector('.qty-input');
      const display = form?.querySelector('.qty-display');
      if (input) {
        const val = Math.max(1, (parseInt(input.value) || 1) - 1);
        input.value = val;
        if (display) display.textContent = val;
      }
      return;
    }
  });

  // Soumission AJAX du formulaire d'ajout au panier
  document.addEventListener('submit', async e => {
    const form = e.target.closest('.add-to-cart-form');
    if (!form) return;

    e.preventDefault();
    const btn = form.querySelector('.btn-add-cart');
    const label = btn ? btn.querySelector('.btn-label') : null;
    const originalText = label ? label.textContent : '＋ Commander';

    if (btn) btn.disabled = true;

    try {
      const res = await fetch(form.action, {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': getCsrf(),
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        },
        body: new FormData(form)
      });

      if (!res.ok) throw new Error('Erreur réseau');
      const data = await res.json();

      if (data.success) {
        // Mise à jour de tous les compteurs d'articles
        $$('[data-count]').forEach(el => el.textContent = data.cart_count);
        $$('.badge-count').forEach(el => {
          el.textContent = data.cart_count;
          el.style.display = data.cart_count > 0 ? 'inline-block' : 'none';
        });

        // Mise à jour de tous les totaux
        $$('[data-total]').forEach(el => el.textContent = data.cart_total_formatted);

        // Affichage de la barre de commande
        const cbar = document.getElementById('cbar');
        if (cbar) {
          cbar.style.display = 'flex';
        }

        // Feedback visuel sur le bouton
        if (label) {
          label.textContent = '✓ Ajouté !';
          if (btn) btn.style.background = '#2E7D32';
          setTimeout(() => {
            label.textContent = originalText;
            if (btn) btn.style.background = '';
          }, 1200);
        }

        // Remettre la quantité à 1
        const input = form.querySelector('.qty-input');
        const display = form.querySelector('.qty-display');
        if (input) input.value = 1;
        if (display) display.textContent = 1;
      }
    } catch (err) {
      console.error(err);
      // En cas d'échec JS, soumettre le formulaire classiquement
      form.submit();
    } finally {
      if (btn) btn.disabled = false;
    }
  });

  // ── Panier : Modification des quantités sur la page panier ──
  document.addEventListener('click', async e => {
    const btnPlus = e.target.closest('.btn-cart-plus');
    const btnMinus = e.target.closest('.btn-cart-minus');
    if (!btnPlus && !btnMinus) return;

    const form = (btnPlus || btnMinus).closest('.cart-update-form');
    if (!form) return;

    const input = form.querySelector('.cart-qty-val');
    const display = form.querySelector('.cart-qty-display');
    if (!input) return;

    let currentQty = parseInt(input.value) || 1;
    let newQty = btnPlus ? currentQty + 1 : currentQty - 1;

    if (newQty <= 0) {
      if (!confirm('Voulez-vous retirer cet article du panier ?')) return;
      newQty = 0;
    }

    input.value = newQty;
    if (display) display.textContent = newQty;

    const row = form.closest('[data-line]');
    const formData = new FormData(form);
    formData.set('quantity', newQty);

    try {
      const res = await fetch(form.action, {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': getCsrf(),
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        },
        body: formData
      });

      if (!res.ok) throw new Error('Erreur mise à jour');
      const data = await res.json();

      if (data.success) {
        if (data.item_deleted && row) {
          row.remove();
          // S'il n'y a plus d'articles, recharger pour afficher "panier vide"
          if (data.cart_count === 0) {
            window.location.reload();
            return;
          }
        } else if (row) {
          const lineTotal = row.querySelector('[data-line-total]');
          if (lineTotal) lineTotal.textContent = data.line_total_formatted;
        }

        $$('[data-count]').forEach(el => el.textContent = data.cart_count);
        $$('.badge-count').forEach(el => {
          el.textContent = data.cart_count;
          el.style.display = data.cart_count > 0 ? 'inline-block' : 'none';
        });

        $$('[data-total]').forEach(el => el.textContent = data.cart_total_formatted);

        $$('[data-grand]').forEach(el => {
          const fee = +el.dataset.fee || 0;
          el.textContent = fmt(data.cart_total + fee);
        });
      }
    } catch (err) {
      console.error(err);
      form.submit();
    }
  });

  // Interrupteurs : <button class="sw" aria-pressed data-on="Ouvert" data-off="Fermé">
  $$('.sw').forEach(b => b.addEventListener('click', () => {
    const on = b.getAttribute('aria-pressed') !== 'true';
    b.setAttribute('aria-pressed', on);
    const l = b.querySelector('.lbl'); if (l && b.dataset.on) l.textContent = on ? b.dataset.on : b.dataset.off;
  }));

  // Code OTP à 6 cases
  $$('.otp').forEach(g => {
    const i = [...g.querySelectorAll('input')];
    i.forEach((x, k) => {
      x.addEventListener('input', () => { x.value = x.value.replace(/\D/g, '').slice(0, 1); if (x.value && i[k + 1]) i[k + 1].focus(); });
      x.addEventListener('keydown', e => { if (e.key === 'Backspace' && !x.value && i[k - 1]) i[k - 1].focus(); });
    });
  });

  // Minuterie d'acceptation : <b data-countdown="60">
  $$('[data-countdown]').forEach(e => {
    let s = +e.dataset.countdown;
    const t = () => (e.textContent = s > 0 ? s + ' s' : 'délai dépassé');
    t(); const h = setInterval(() => { s--; t(); if (s <= 0) clearInterval(h); }, 1000);
  });

  // Test du son (doit suivre une interaction pour être autorisé par le navigateur)
  $$('[data-beep]').forEach(b => b.addEventListener('click', () => {
    const C = window.AudioContext || window.webkitAudioContext; if (!C) return;
    const c = new C(), o = c.createOscillator(), g = c.createGain();
    o.connect(g); g.connect(c.destination); o.frequency.value = 880; g.gain.value = .15;
    o.start(); o.stop(c.currentTime + .4);
  }));

  $$('[data-confirm]').forEach(e => e.addEventListener('click', ev => { if (!confirm(e.dataset.confirm)) ev.preventDefault(); }));
})();
