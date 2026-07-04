// ============================================================
// STAGECONNECT — js/app.js
// Utilitaires partagés entre toutes les pages
// ============================================================

const API_AUTH  = '/stageconnectprojet/api/auth.php';
const API_OFF   = '/stageconnectprojet/api/offres.php';
const API_CUR   = '/stageconnectprojet/api/cursus.php';
const API_CAND  = '/stageconnectprojet/api/candidatures.php';

// ---- Session ----
async function verifierSession(roleAttendu) {
  try {
    const res  = await fetch(`${API_AUTH}?action=moi`);
    const data = await res.json();
    if (!data.user) { window.location.href = '/stageconnectprojet/index.html'; return null; }
    if (roleAttendu && data.user.role !== roleAttendu) {
      window.location.href = data.user.role === 'etudiant'
        ? '/stageconnectprojet/etudiant/recherche.html'
        : '/stageconnectprojet/entreprise/candidatures.html';
      return null;
    }
    return data.user;
  } catch(e) {
    window.location.href = '/stageconnectprojet/index.html';
    return null;
  }
}

async function deconnecter() {
  await fetch(`${API_AUTH}?action=deconnexion`);
  window.location.href = '/stageconnectprojet/index.html';
}

// ---- Toast ----
function toast(msg, type = 'ok') {
  let el = document.getElementById('_toast');
  if (!el) {
    el = document.createElement('div');
    el.id = '_toast';
    el.style.cssText = 'position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:10px;font-size:14px;z-index:9999;opacity:0;transform:translateY(8px);transition:all .3s;pointer-events:none;color:#fff;max-width:320px';
    document.body.appendChild(el);
  }
  el.textContent = msg;
  el.style.background = type === 'err' ? '#A32D2D' : type === 'warn' ? '#854F0B' : '#1a1a18';
  el.style.opacity = '1'; el.style.transform = 'translateY(0)';
  clearTimeout(el._t);
  el._t = setTimeout(() => { el.style.opacity='0'; el.style.transform='translateY(8px)'; }, 3000);
}

// ---- Loader ----
function showLoader(containerId, msg = 'Chargement...') {
  const el = document.getElementById(containerId);
  if (el) el.innerHTML = `<div style="text-align:center;padding:3rem;color:#888780;font-size:14px">${msg}</div>`;
}

// ---- Initiales ----
function initiales(nom, prenom = '') {
  return ((prenom[0] || '') + (nom[0] || '')).toUpperCase() || '??';
}

// ---- Couleur avatar cyclique ----
const COULEURS_AV = [
  {bg:'#EEEDFE',txt:'#3C3489'},
  {bg:'#E1F5EE',txt:'#085041'},
  {bg:'#FAEEDA',txt:'#633806'},
  {bg:'#EAF3DE',txt:'#27500A'},
];
function couleurAv(i) { return COULEURS_AV[Math.abs(i) % COULEURS_AV.length]; }

// ---- Badge statut candidature ----
function badgeStatut(statut) {
  const map = {
    en_attente: {cls:'ba', label:'En attente'},
    vue:        {cls:'bp', label:'Consultée'},
    retenue:    {cls:'bt', label:'✓ Retenue'},
    refusee:    {cls:'br', label:'Refusée'},
  };
  const s = map[statut] || {cls:'bg', label: statut};
  return `<span class="badge ${s.cls}">${s.label}</span>`;
}

// ---- Escaper HTML ----
function esc(str) {
  return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ---- Debounce ----
function debounce(fn, ms) {
  let t;
  return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
}