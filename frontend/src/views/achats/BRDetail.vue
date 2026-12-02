<template>
  <div class="br-detail-view">
    <Transition name="fade">
      <div v-if="saving || loading" class="loading-overlay">
        <div class="loader-ring"><div></div><div></div><div></div><div></div></div>
        <p class="loading-label">{{ saving ? 'Enregistrement...' : 'Chargement...' }}</p>
      </div>
    </Transition>

    <ConfirmModal 
      :show="showConfirm"
      title="Générer la Facture d'Achat"
      message="Voulez-vous transformer ce Bon de Réception en Facture d'Achat ? Cela générera et validera la facture ainsi que la dette fournisseur associée."
      confirmText="Générer la Facture"
      @confirm="executeTransform"
      @cancel="showConfirm = false"
    />

    <ConfirmModal 
      :show="showConfirmAnnuler"
      title="Annuler ce Bon de Réception"
      message="Attention : Cette action annulera le BR et RESTAURERA les stocks (mouvements inverses). Si ce BR est déjà facturé, l'annulation est impossible. Continuer ?"
      confirmText="Oui, Annuler le BR"
      @confirm="executeAnnuler"
      @cancel="showConfirmAnnuler = false"
    />

    <div class="topbar">
      <div class="topbar-left">
        <router-link to="/bons-reception" class="back-btn" title="Retour aux réceptions">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
        </router-link>
        <div class="breadcrumb">
          <span class="breadcrumb-parent">Achats</span>
          <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
          <span class="breadcrumb-current">{{ isNew ? 'Nouveau Bon de Réception' : (brData.numero || 'Chargement...') }}</span>
        </div>
      </div>
      <div class="topbar-actions">
        <button v-if="!isNew" class="btn-secondary-custom" @click="imprimer">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
          <span>Imprimer</span>
        </button>

        <button v-if="!isNew && brData.statut !== 'annule'" class="btn-secondary-custom danger-text" @click="showConfirmAnnuler = true">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
          <span>Annuler BR</span>
        </button>

        <button v-if="!isNew && !hasFacture && brData.statut !== 'annule'" class="btn-secondary-custom accent-text" @click="transformToFactureAchat" :disabled="saving">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          <span>Facturer l'achat</span>
        </button>

        <router-link v-if="!isNew && activeFacture" :to="`/factures-achats/${activeFacture.id}`" class="btn-secondary-custom accent-text" style="text-decoration: none;">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><polyline points="9 15 11 17 15 13"/></svg>
          <span>Facture : {{ activeFacture.numero }}</span>
        </router-link>
        
        <button v-if="isNew" class="btn-save br-theme-btn" @click="save" :disabled="saving">
          <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
          <span>Enregistrer</span>
        </button>
      </div>
    </div>

    <div class="hero-header">
      <div class="hero-avatar br-theme">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 8l-2-2H5L3 8v11a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8z"/><path d="M3 8h18"/><path d="M10 12h4"/></svg>
      </div>
      <div class="hero-meta">
        <div class="hero-type-badge"><span class="dot"></span>Bon de Réception</div>
        <h1 class="hero-name">{{ isNew ? 'Établir une réception directe' : (brData.numero || 'Bon de Réception') }}</h1>
        <p class="hero-sub" v-if="brData.fournisseur_societe || brData.fournisseur?.societe || form.fournisseur_id">Expéditeur : <strong>{{ brData.fournisseur_societe || brData.fournisseur?.societe || selectedSupplierName || '...' }}</strong></p>
      </div>
      <div v-if="!isNew" class="hero-badges">
        <div class="hero-status-badge success" :class="{ 'status-cancelled-hero': brData.statut === 'annule' }">
          {{ brData.statut === 'annule' ? 'ANNULÉ' : 'REÇU' }}
        </div>
        <router-link v-if="activeFacture" :to="`/factures-achats/${activeFacture.id}`" class="hero-status-badge billed-badge" title="Ouvrir la facture d'achat">
          FACTURÉ · {{ activeFacture.numero }}
        </router-link>
        <span v-else-if="brData.statut !== 'annule'" class="hero-status-badge unbilled-badge">
          NON FACTURÉ
        </span>
      </div>
    </div>

    <div v-if="brData.statut === 'annule'" class="cancelled-watermark">ANNULÉ</div>

    <div class="kpi-strip">
      <div class="kpi-item neutral">
        <div class="kpi-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></div>
        <div class="kpi-body">
          <p class="kpi-label">Articles Reçus</p>
          <p class="kpi-value">{{ totalArticlesRecus }} <span>Unités</span></p>
        </div>
      </div>
      <div class="kpi-divider"></div>
      <div class="kpi-item br-accent">
        <div class="kpi-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></div>
        <div class="kpi-body">
          <p class="kpi-label">Date Réception</p>
          <p class="kpi-value">{{ isNew ? formatDate(form.date_reception) : formatDate(brData.date_reception) }}</p>
        </div>
      </div>
      <div class="kpi-divider"></div>
      <div class="kpi-item br-accent">
        <div class="kpi-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
        <div class="kpi-body">
          <p class="kpi-label">Montant TTC</p>
          <p class="kpi-value highlighted-kpi">{{ formatMoney(totalTTC) }} <span>DH</span></p>
        </div>
      </div>
    </div>

    <div class="content-grid">
      <section v-if="isNew" class="info-card">
          <div class="card-header">
            <div class="card-header-icon br-icon"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
            <h3>Origine & Destination</h3>
          </div>
          <div class="card-body edit-form">
            <div class="form-row-custom">
              <div class="form-group-custom">
                <label>Fournisseur *</label>
                <select v-model="form.fournisseur_id" :class="{ 'input-error': errors.fournisseur_id }">
                  <option value="" disabled>Choisir un fournisseur...</option>
                  <option v-for="f in fournisseurs" :key="f.id" :value="f.id">{{ f.societe }}</option>
                </select>
                <span v-if="errors.fournisseur_id" class="error-text">{{ errors.fournisseur_id }}</span>
              </div>
              <div class="form-group-custom">
                <label>Date Réception</label>
                <input v-model="form.date_reception" type="date" />
              </div>
            </div>
            <div class="form-group-custom mt-2">
              <label>Dépôt de Stockage (Entrepôt) *</label>
              <select v-model="form.entrepot_id" class="accent-select" :class="{ 'input-error': errors.entrepot_id }">
                <option v-for="e in warehouses" :key="e.id" :value="e.id">
                  {{ e.nom }} {{ e.is_default ? '(Par défaut)' : '' }}
                </option>
              </select>
              <span v-if="errors.entrepot_id" class="error-text">{{ errors.entrepot_id }}</span>
            </div>
          </div>
        </section>

        <section class="info-card">
          <div class="card-header table-header-actions">
            <div class="card-header-icon br-icon"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg></div>
            <h3>Articles de la réception</h3>
            <button v-if="isNew" class="btn-add-line" @click="addLine">
              <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
              Ajouter une ligne
            </button>
          </div>
          <div class="card-body p-0">
            <div class="product-search-bar-container" v-if="isNew">
              <div class="search-input-wrapper">
                <svg class="search-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input 
                   type="text" 
                   v-model="searchQuery" 
                   @input="onSearchInput"
                   @keydown.enter.prevent="selectFirstProduct"
                   placeholder="Scanner un code-barres ou rechercher (référence, désignation)..." 
                   class="search-input"
                />
                
                <ul v-if="searchResults.length > 0" class="search-dropdown">
                  <li 
                    v-for="prod in searchResults" 
                    :key="prod.id" 
                    @click="ajouterProduitAuDocument(prod)"
                    class="search-item"
                  >
                    <div class="prod-info">
                      <span class="prod-ref" v-if="prod.reference || prod.code_barre">[{{ prod.reference || prod.code_barre }}]</span>
                      <span class="prod-name">{{ prod.designation }}</span>
                    </div>
                    <div class="prod-price">{{ formatMoney(prod.prix_ht_achat || 0) }} DH HT</div>
                  </li>
                </ul>

                <div v-if="searchQuery.length >= 2 && searchResults.length === 0" class="search-dropdown empty-result">
                  Aucun article trouvé pour "{{ searchQuery }}"
                </div>
              </div>
            </div>
            <table class="saas-table">
              <thead>
                <tr>
                  <th :style="{ width: isNew ? '34%' : '30%' }">Désignation de l'article</th>
                  <th v-if="!isNew" style="width: 10%" class="text-center">Qté Comm.</th>
                  <th style="width: 12%; padding: 13px 4px;" class="text-center">Qté Reçue</th>
                  <th style="width: 14%; padding: 13px 4px;" class="text-center">P.U HT (Achat)</th>
                  <th :style="{ width: isNew ? '10%' : '8%', padding: '13px 4px' }" class="text-center">TVA</th>
                  <th style="width: 13%; padding: 13px 10px;" class="text-center">Total HT</th>
                  <th style="width: 13%; padding: 13px 10px;" class="text-center">Total TTC</th>
                  <th v-if="isNew" style="width: 4%"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(l, idx) in form.lignes" :key="idx" class="ligne-row">
                  <td>
                    <template v-if="isNew">
                      <select v-model="l.produit_id" @change="onProduitSelect(l)" class="select-inline-table">
                        <option value="">-- Texte libre --</option>
                        <option v-for="p in produits" :key="p.id" :value="p.id">[{{ p.reference }}] {{ p.designation }}</option>
                      </select>
                      <textarea v-model="l.designation" class="input-inline-sub" :class="{ 'input-error': errors[`ligne_${idx}_designation`] }" placeholder="Description..."></textarea>
                      <span v-if="errors[`ligne_${idx}_designation`]" class="error-text">Désignation requise</span>
                    </template>
                    <template v-else>
                      <div class="article-name">{{ l.designation }}</div>
                      <div class="article-sub" v-if="l.produit_reference || l.produit?.reference">Réf : {{ l.produit_reference || l.produit?.reference }}</div>
                    </template>
                  </td>
                  <td v-if="!isNew" class="text-center text-muted font-medium">{{ l.quantite_commandee }}</td>
                  <td class="text-center">
                    <input v-if="isNew" v-model="l.quantite_recue" type="number" step="0.01" class="input-inline-table text-center" />
                    <span v-else class="status-pill status-br-light font-black" style="display: inline-block;">{{ l.quantite_recue }}</span>
                  </td>
                  <td class="text-center">
                    <input v-if="isNew" v-model="l.prix_unitaire" type="number" step="0.01" class="input-inline-table text-center mono" />
                    <span v-else class="text-center mono" style="display:block;">{{ formatMoney(l.prix_unitaire) }}</span>
                  </td>
                  <td class="text-center">
                    <select v-if="isNew" v-model="l.taux_tva" class="input-inline-table text-center">
                      <option v-for="t in tauxTvaList" :key="t.id" :value="parseFloat(t.taux)">{{ parseFloat(t.taux) }}%</option>
                    </select>
                    <span v-else class="text-center" style="display:block;">{{ getLigneTva(l) }}%</span>
                  </td>
                  <td class="text-center mono font-bold">{{ formatMoney(getLigneHT(l)) }}</td>
                  <td class="text-center mono font-bold accent">{{ formatMoney(getLigneTTC(l)) }}</td>
                  <td v-if="isNew" class="text-center">
                    <button @click="removeLine(idx)" class="btn-row-delete"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 6h18m-2 0v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6m3 0V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg></button>
                  </td>
                </tr>
                <tr v-if="isNew && form.lignes.length === 0">
                    <td colspan="7" class="text-center" style="padding: 40px; color: var(--c-muted); font-style: italic; font-size: 0.85rem;">
                      Utilisez la barre de recherche ci-dessus pour scanner ou ajouter un article.
                    </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="bottom-grid">
          <div class="bottom-left">
            <section class="info-card">
              <div class="card-header">
                <div class="card-header-icon notes"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></div>
                <h3>Observations</h3>
              </div>
              <div class="card-body">
                <textarea v-model="form.observations" rows="5" class="textarea-custom" placeholder="Notes sur la réception..."></textarea>
              </div>
            </section>
          </div>

          <div class="bottom-right">
            <section class="info-card">
              <div class="card-header">
                <div class="card-header-icon"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></div>
                <h3>Informations</h3>
              </div>
              <div class="card-body p-0">
                <div class="info-item">
                  <span class="info-label">Date Réception</span>
                  <span class="info-value">{{ isNew ? formatDate(form.date_reception) : formatDate(brData.date_reception) }}</span>
                </div>
                <div class="info-item" v-if="!isNew && brData.entrepot">
                  <span class="info-label">Entrepôt de stockage</span>
                  <span class="info-value accent">{{ brData.entrepot.nom }}</span>
                </div>
                <div v-if="!isNew && (brData.commande_numero || brData.commande?.numero)" class="info-item">
                  <span class="info-label">Commande N°</span>
                  <span class="info-value mono accent">{{ brData.commande_numero || brData.commande?.numero }}</span>
                </div>
                <div v-if="!isNew" class="info-item">
                  <span class="info-label">Statut Facturation</span>
                  <div v-if="activeFacture" class="info-billing-row">
                    <span class="billing-pill billed">Facturée</span>
                    <router-link :to="`/factures-achats/${activeFacture.id}`" class="billing-link mono">
                      {{ activeFacture.numero }} →
                    </router-link>
                  </div>
                  <span v-else-if="brData.statut === 'annule'" class="info-value text-muted">Annulé (non facturable)</span>
                  <div v-else class="info-billing-row">
                    <span class="billing-pill unbilled">Non facturée (À facturer)</span>
                  </div>
                </div>
              </div>
            </section>

            <section class="info-card side-card totals-premium-card-br">
              <div class="card-header-br">
                <h3>Résumé financier</h3>
              </div>
              <div class="total-inner-br">
                <div class="total-row-br">
                  <span class="total-label-br">Total Net HT</span>
                  <span class="total-value-br mono">{{ formatMoney(totalHT) }} DH</span>
                </div>
                <div class="total-row-br">
                  <span class="total-label-br">TVA Totale</span>
                  <span class="total-value-br mono">{{ formatMoney(totalTVA) }} DH</span>
                </div>
                <div class="total-row-br main-total-br">
                  <span class="label-main-br">NET TTC</span>
                  <span class="amount-br mono">{{ formatMoney(totalTTC) }} DH</span>
                </div>
              </div>
            </section>
          </div>
        </div>
      </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import api from '../../services/api'
import { toast } from '../../services/toastService'
import ConfirmModal from '../../components/shared/ConfirmModal.vue'

const router = useRouter()
const route = useRoute()
const isNew = computed(() => route.params.id === 'new')
const saving = ref(false)
const loading = ref(true)
const showConfirm = ref(false)
const brData = ref({})
const activeFacture = computed(() =>
  (brData.value.factures || []).find(f => f.statut !== 'annule' && !f.deleted_at) || null
)
const hasFacture = computed(() => !!activeFacture.value)
const showConfirmAnnuler = ref(false)
const form = ref({
  fournisseur_id: '',
  date_reception: new Date().toISOString().substring(0, 10),
  observations: '',
  entrepot_id: null,
  lignes: []
})

const fournisseurs = ref([])
const produits = ref([])
const warehouses = ref([])
const tauxTvaList = ref([])
const errors = reactive({})

// --- RECHERCHE INTELLIGENTE (DOUCHETTE & AUTOCOMPLETE) ---
const searchQuery = ref('')
const searchResults = ref([])

function onSearchInput() {
  const q = searchQuery.value.toLowerCase().trim()
  if (q.length < 2) {
    searchResults.value = []
    return
  }
  searchResults.value = produits.value.filter(p => 
    (p.designation && p.designation.toLowerCase().includes(q)) || 
    (p.reference && p.reference.toLowerCase().includes(q)) || 
    (p.code_barre && p.code_barre.toLowerCase().includes(q))
  ).slice(0, 10) 
}

function selectFirstProduct() {
  if (searchResults.value.length > 0) {
    ajouterProduitAuDocument(searchResults.value[0])
  } else if (searchQuery.value.length > 0) {
    toast.error("Article introuvable pour cette recherche/scan.")
    searchQuery.value = ''
    searchResults.value = []
  }
}

function ajouterProduitAuDocument(produit) {
  const pu = produit.prix_ht_achat || 0
  const defTva = tauxTvaList.value.find(t => t.is_default)
  const defaultRate = defTva ? parseFloat(defTva.taux) : 20

  form.value.lignes.push({
    produit_id: produit.id,
    designation: produit.designation,
    quantite_commandee: 0,
    quantite_recue: 1,
    prix_unitaire: pu,
    taux_tva: (produit.taux_tva !== null && produit.taux_tva !== undefined) ? parseFloat(produit.taux_tva) : defaultRate
  })
  searchQuery.value = ''
  searchResults.value = []
}
// ---------------------------------------------------------

const totalArticlesRecus = computed(() => {
  return form.value.lignes.reduce((sum, l) => sum + (parseFloat(l.quantite_recue) || 0), 0)
})

function getLigneTva(ligne) {
  if (ligne.taux_tva !== undefined && ligne.taux_tva !== null && ligne.taux_tva !== '') {
    return parseFloat(ligne.taux_tva)
  }
  if (ligne.produit && ligne.produit.taux_tva !== undefined && ligne.produit.taux_tva !== null) {
    return parseFloat(ligne.produit.taux_tva)
  }
  return 20
}

function getLigneHT(ligne) {
  return (parseFloat(ligne.quantite_recue) || 0) * (parseFloat(ligne.prix_unitaire) || 0)
}

function getLigneTTC(ligne) {
  const ht = getLigneHT(ligne)
  return ht * (1 + getLigneTva(ligne) / 100)
}

const totalHT = computed(() => {
  return form.value.lignes.reduce((sum, l) => sum + getLigneHT(l), 0)
})

const totalTVA = computed(() => {
  return form.value.lignes.reduce((sum, l) => sum + getLigneHT(l) * (getLigneTva(l) / 100), 0)
})

const totalTTC = computed(() => totalHT.value + totalTVA.value)

const selectedSupplierName = computed(() => {
  const f = fournisseurs.value.find(x => x.id === form.value.fournisseur_id)
  return f ? f.societe : ''
})

function formatMoney(v) { return parseFloat(v || 0).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }

function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('fr-FR')
}

function addLine() {
  const defTva = tauxTvaList.value.find(t => t.is_default)
  const tvaRate = defTva ? parseFloat(defTva.taux) : 20
  form.value.lignes.push({ produit_id: '', designation: '', quantite_commandee: 0, quantite_recue: 1, prix_unitaire: 0, taux_tva: tvaRate })
}
function removeLine(idx) { form.value.lignes.splice(idx, 1) }

function onProduitSelect(ligne) {
  const p = produits.value.find(x => x.id === ligne.produit_id)
  if (p) {
    const defTva = tauxTvaList.value.find(t => t.is_default)
    const defaultRate = defTva ? parseFloat(defTva.taux) : 20
    
    ligne.designation = p.designation
    ligne.prix_unitaire = p.prix_ht_achat || 0
    ligne.taux_tva = (p.taux_tva !== null && p.taux_tva !== undefined) ? parseFloat(p.taux_tva) : defaultRate
  }
}

function validateForm() {
  Object.keys(errors).forEach(key => delete errors[key])
  let isValid = true

  if (!form.value.fournisseur_id) {
    errors.fournisseur_id = "Fournisseur requis"
    isValid = false
  }
  if (!form.value.entrepot_id) {
    errors.entrepot_id = "Entrepôt requis"
    isValid = false
  }
  if (form.value.lignes.length === 0) {
    toast.error('Ajoutez au moins une ligne d\'article')
    return false
  }

  form.value.lignes.forEach((l, idx) => {
    if (!l.designation || l.designation.trim() === '') {
       errors[`ligne_${idx}_designation`] = true
       isValid = false
    }
  })

  if (!isValid) {
    toast.warning('Veuillez remplir les champs obligatoires.')
  }
  return isValid
}

async function save() {
  if (!validateForm()) return
  
  const payload = {
    ...form.value,
    lignes: form.value.lignes.map(l => ({
      ...l,
      produit_id: l.produit_id || null
    }))
  }

  saving.value = true
  try {
    const { data } = await api.post('/bons-reception', payload)
    toast.success('Bon de réception créé !')
    setTimeout(() => router.push('/bons-reception'), 1000)
  } catch (e) {
    toast.error('Erreur: ' + (e.response?.data?.message || e.message))
  } finally { saving.value = false }
}

async function transformToFactureAchat() {
  if (hasFacture.value || saving.value) return
  showConfirm.value = true
}

async function executeTransform() {
  if (hasFacture.value || saving.value) return
  showConfirm.value = false
  saving.value = true
  try {
    const { data } = await api.post(`/workflow/br-to-facture-achat/${route.params.id}`)
    toast.success('Facture d\'achat générée : ' + data.numero)
    await loadBR()
    setTimeout(() => router.push(`/factures-achats/${data.id}`), 1000)
  } catch (e) {
    toast.error('Erreur: ' + (e.response?.data?.message || e.message))
    await loadBR()
  } finally { saving.value = false }
}

async function executeAnnuler() {
  showConfirmAnnuler.value = false
  loading.value = true
  try {
    const { data } = await api.post(`/bons-reception/${route.params.id}/annuler`)
    toast.success(data.message)
    await loadBR()
  } catch (err) {
    toast.error(err.response?.data?.message || 'Erreur lors de l\'annulation')
  } finally {
    loading.value = false
  }
}

async function loadBR() {
  const { data } = await api.get(`/bons-reception/${route.params.id}`)
  const raw = data.data || data
  brData.value = raw
  form.value.lignes = raw.lignes || []
  form.value.observations = raw.observations || ''
}

function imprimer() {
  window.open(`/print/br/${route.params.id}`, '_blank')
}

onMounted(async () => {
  loading.value = true
  try {
    const [fRes, pRes, wRes, tvaRes] = await Promise.all([
      api.get('/fournisseurs', { params: { per_page: 500 } }),
      api.get('/produits', { params: { per_page: 500 } }),
      api.get('/parametrage/referentiels/entrepots'),
      api.get('/parametrage/referentiels/taux-tva')
    ])
    fournisseurs.value = fRes.data.data || fRes.data || []
    produits.value = (pRes.data.data || pRes.data || []).filter(p => p.is_actif !== false)
    warehouses.value = wRes.data.data || wRes.data || []
    tauxTvaList.value = tvaRes.data.data || tvaRes.data || []

    // Set default warehouse
    if (!form.value.entrepot_id) {
      const def = warehouses.value.find(w => w.is_default)
      if (def) form.value.entrepot_id = def.id
    }

    if (!isNew.value) {
      const { data } = await api.get(`/bons-reception/${route.params.id}`)
      const raw = data.data || data
      brData.value = raw
      form.value.lignes = raw.lignes || []
      form.value.observations = raw.observations || ''
    }
  } catch (e) {
    console.error(e)
    toast.error('Erreur de chargement')
  } finally { loading.value = false }
})
</script>

<style scoped>
/* ─── Design Tokens (Amber Theme for BR) ─── */
.br-detail-view {
  --c-bg: #F7F8FA; --c-surface: #FFFFFF; --c-border: #E8EAEE;
  --c-text: #1A1D23; --c-muted: #6B7280; --c-accent: #F59E0B;
  --c-accent-bg: #FFFBEB;
  padding: 12px 28px 48px; background: var(--c-bg); min-height: 100vh; 
}

/* ─── Top Bar ─── */
.topbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.topbar-left { display: flex; align-items: center; gap: 12px; }
.back-btn { width: 34px; height: 34px; border-radius: 50%; border: 1.5px solid #D5D9E2; background: #fff; display: flex; align-items: center; justify-content: center; color: var(--c-muted); text-decoration: none; transition: all .2s; }
.back-btn:hover { border-color: var(--c-accent); color: var(--c-accent); }
.breadcrumb { display: flex; align-items: center; gap: 6px; font-size: .82rem; font-weight: 500; }
.breadcrumb-current { color: var(--c-text); font-weight: 700; }

.topbar-actions { display: flex; align-items: center; gap: 10px; }
.btn-save { background: var(--c-accent); color: #fff; border: none; padding: 8px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; gap: 8px; box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2); }
.br-theme-btn { background: #F59E0B; }
.btn-secondary-custom { background: #fff; color: var(--c-muted); border: 1.5px solid #D5D9E2; padding: 8px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; gap: 8px; }
.accent-text { color: var(--c-accent); border-color: var(--c-accent-bg); }

/* ─── Hero Header ──── */
.hero-header { display: flex; align-items: center; gap: 20px; background: #fff; padding: 16px 24px; border-radius: 16px; border: 1px solid var(--c-border); margin-bottom: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
.br-theme { background: linear-gradient(135deg, #F59E0B, #D97706); color: #fff; }
.hero-avatar { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-weight: 800; }
.hero-name { font-size: 1.4rem; font-weight: 800; margin: 0; color: var(--c-text); }
.hero-type-badge { display: flex; align-items: center; gap: 5px; font-size: .65rem; font-weight: 700; text-transform: uppercase; color: #D97706; margin-bottom: 2px; }
.hero-type-badge .dot { width: 6px; height: 6px; background: #D97706; border-radius: 50%; }
.hero-status-badge { padding: 6px 14px; border-radius: 100px; font-size: .7rem; font-weight: 800; text-transform: uppercase; text-decoration: none; display: inline-flex; align-items: center; }
.hero-status-badge.success { background: #FEF3C7; color: #92400E; }
.hero-badges { margin-left: auto; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.hero-status-badge.billed-badge { background: #ECFDF5; color: #059669; border: 1px solid #A7F3D0; transition: all .15s; }
.hero-status-badge.billed-badge:hover { background: #D1FAE5; }
.hero-status-badge.unbilled-badge { background: #F1F5F9; color: #64748B; border: 1px solid #E2E8F0; }

/* ─── KPI Strip ─── */
.kpi-strip { display: flex; background: #fff; border: 1px solid var(--c-border); border-radius: 16px; margin-bottom: 24px; overflow: hidden; }
.kpi-item { flex: 1; padding: 18px 22px; display: flex; align-items: center; gap: 14px; }
.kpi-divider { width: 1px; background: var(--c-border); margin: 12px 0; }
.kpi-icon { width: 38px; height: 38px; border-radius: 8px; display: flex; align-items: center; justify-content: center; }
.kpi-item.br-accent .kpi-icon { background: #FFFBEB; color: #F59E0B; }
.kpi-item.neutral .kpi-icon { background: #F1F5F9; color: #475569; }
.kpi-label { font-size: .68rem; font-weight: 700; text-transform: uppercase; color: var(--c-muted); margin-bottom: 3px; }
.kpi-value { font-size: 1.25rem; font-weight: 800; margin: 0; }
.kpi-value.highlighted-kpi { font-size: 1.4rem; font-weight: 900; color: var(--c-accent); }
.kpi-value span { font-size: .7rem; opacity: .6; margin-left: 3px; }

/* ─── Grid ─── */
.content-grid { display: flex; flex-direction: column; gap: 20px; }
.info-card { background: #fff; border: 1px solid var(--c-border); border-radius: 16px; overflow: hidden; }
.card-header { display: flex; align-items: center; gap: 10px; padding: 14px 20px; background: #F9FAFB; border-bottom: 1px solid var(--c-border); }
.card-header h3 { font-size: .75rem; font-weight: 700; text-transform: uppercase; color: var(--c-muted); margin: 0; }
.card-header-icon { width: 28px; height: 28px; border-radius: 7px; background: #FFFBEB; color: #F59E0B; display: flex; align-items: center; justify-content: center; }
.table-header-actions { justify-content: space-between; padding-right: 12px; }

/* ─── Forms ─── */
.edit-form { padding: 20px; display: flex; flex-direction: column; gap: 18px; }
.form-group-custom { display: flex; flex-direction: column; gap: 6px; flex: 1; }
.form-group-custom label { font-size: .7rem; font-weight: 700; color: var(--c-muted); text-transform: uppercase; }
.form-row-custom { display: flex; gap: 16px; }
input, select, textarea { padding: 10px; border: 1.5px solid #D5D9E2; border-radius: 8px; font-size: .9rem; background: #fff; width: 100%; outline: none; }
.accent-select { border-color: var(--c-accent); background: var(--c-accent-bg); font-weight: 700; color: #92400E; }

/* ─── Table ─── */
.saas-table { width: 100%; border-collapse: collapse; table-layout: fixed; min-width: 950px; }
.saas-table th { background: #F9FAFB; padding: 13px 10px; font-size: .63rem; font-weight: 700; text-transform: uppercase; color: var(--c-muted); text-align: left; border-bottom: 2px solid var(--c-border); letter-spacing: .04em; }
.saas-table th.text-center { text-align: center; }
.saas-table th.text-right { text-align: right; }
.saas-table td { padding: 14px 10px; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
.saas-table td.text-center { text-align: center; }
.saas-table td.text-right { text-align: right; }

.ligne-row { background: #FCFDFE; transition: background .15s; }
.ligne-row:nth-child(even) { background: #F5F8FF; }
.ligne-row:hover { background: #EEF4FF !important; }
.ligne-row:last-child td { border-bottom: none; }

.article-name { font-size: .88rem; font-weight: 700; color: var(--c-text); }
.article-sub { font-size: .72rem; color: var(--c-muted); margin-top: 2px; }
.select-inline-table { width: 100%; border: 1px solid #E2E8F0; border-radius: 6px; font-weight: 700; color: #D97706; padding: 8px 10px; background: #fff; margin-bottom: 6px; }
.input-inline-sub { width: 100%; border: 1px solid #E2E8F0; border-radius: 6px; font-size: .85rem; color: var(--c-text); padding: 10px; min-height: 50px; font-family: inherit; resize: vertical; display: block; }
.input-inline-table { width: 100%; border: 1.5px solid #D5D9E2; border-radius: 8px; padding: 10px 6px; background: #fff; }

/* ─── BARRE DE RECHERCHE (AUTOCOMPLETE / DOUCHETTE) ─── */
.product-search-bar-container { padding: 16px 20px; border-bottom: 1px dashed var(--c-border); background: #FCFDFE; }
.search-input-wrapper { position: relative; max-width: 600px; }
.search-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94A3B8; }
.search-input { width: 100%; padding: 12px 14px 12px 42px; font-size: .9rem; border: 1.5px solid var(--c-accent); border-radius: 10px; box-shadow: 0 0 0 3px var(--c-accent-bg); transition: all 0.2s; background: #fff; outline: none; }
.search-input:focus { border-color: #D97706; box-shadow: 0 0 0 4px #FEF3C7; }

.search-dropdown { position: absolute; top: 100%; left: 0; right: 0; margin-top: 6px; margin-bottom: 0; background: #fff; border: 1px solid #E2E8F0; border-radius: 10px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); z-index: 50; max-height: 280px; overflow-y: auto; list-style: none; padding: 0; }
.search-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #F1F5F9; cursor: pointer; transition: background 0.2s; }
.search-item:last-child { border-bottom: none; }
.search-item:hover { background: #F8FAFC; }
.prod-info { display: flex; align-items: center; gap: 10px; }
.prod-ref { font-family: 'JetBrains Mono', monospace; font-size: .75rem; font-weight: 700; color: var(--c-accent); background: var(--c-accent-bg); padding: 3px 6px; border-radius: 4px; }
.prod-name { font-weight: 600; color: var(--c-text); font-size: .85rem; }
.prod-price { font-family: 'JetBrains Mono', monospace; font-weight: 800; color: #F59E0B; font-size: .85rem; }
.empty-result { padding: 16px; text-align: center; color: var(--c-muted); font-size: .85rem; font-style: italic; }

/* ─── Informations Card ─── */
.info-item { padding: 16px 20px; border-bottom: 1px solid #F1F5F9; display: flex; flex-direction: column; gap: 6px; }
.info-item:last-child { border-bottom: none; }
.info-label { font-size: .68rem; font-weight: 700; color: var(--c-muted); text-transform: uppercase; letter-spacing: .05em; }
.info-value { font-size: 1rem; font-weight: 700; color: var(--c-text); }
.mono { font-family: 'JetBrains Mono', monospace; }
.accent { color: #D97706; }

/* ─── Notes ─── */
.textarea-custom { width: 100%; border: none; font-size: .85rem; line-height: 1.5; outline: none; resize: vertical; padding: 16px; }

/* ─── Utilities ─── */
.loading-overlay { position: fixed; inset: 0; background: rgba(255,255,255,0.7); z-index: 1000; display: flex; flex-direction: column; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
.loader-ring { width: 40px; height: 40px; position: relative; }
.loader-ring div { position: absolute; width: 32px; height: 32px; border: 3px solid transparent; border-top-color: #F59E0B; border-radius: 50%; animation: spin 1s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }

.status-pill { padding: 4px 12px; border-radius: 100px; font-size: .72rem; }
.status-br-light { background: #FFFBEB; color: #92400E; }

.btn-add-line { background: var(--c-accent-bg); color: #92400E; border: none; padding: 4px 12px; border-radius: 6px; font-weight: 700; font-size: .75rem; cursor: pointer; display: flex; align-items: center; gap: 4px; }
.btn-row-delete { background: none; border: none; color: #94A3B8; cursor: pointer; padding: 8px; border-radius: 6px; }
.btn-row-delete:hover { background: #FEE2E2; color: #DC2626; }
.mb-4 { margin-bottom: 16px; }
.mt-2 { margin-top: 8px; }
.mt-4 { margin-top: 16px; }
.p-0 { padding: 0; }
.text-center { text-align: center; }
.text-right { text-align: right; }
.font-bold { font-weight: 700; }
.font-black { font-weight: 900; }
.mono { font-family: 'JetBrains Mono', monospace; }

.toast-notification { position: fixed; top: 1rem; right: 1rem; padding: 0.85rem 1.5rem; border-radius: 8px; z-index: 9999; animation: slideIn 0.3s ease; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
.toast-notification.success { background: #10b981; color: #fff; }
.toast-notification.error { background: #ef4444; color: #fff; }
@keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
.input-error { border-color: #EF4444 !important; background-color: #FEF2F2 !important; }
.error-text { color: #EF4444; font-size: 0.65rem; font-weight: 600; margin-top: 2px; }

.bottom-grid {
  display: grid;
  grid-template-columns: 1fr 380px;
  gap: 20px;
  align-items: start;
  margin-top: 20px;
}
.bottom-left, .bottom-right {
  display: flex;
  flex-direction: column;
  gap: 20px;
}
@media (max-width: 1024px) {
  .bottom-grid {
    grid-template-columns: 1fr;
  }
}

/* ─── Financial Card for BR ─── */
.totals-premium-card-br { background: #FFF; border: 1.5px solid #F59E0B; border-radius: 16px; margin-bottom: 12px; }
.card-header-br { padding: 12px 18px; border-bottom: 1px solid #F1F5F9; }
.card-header-br h3 { font-size: .7rem; font-weight: 800; text-transform: uppercase; color: #64748B; margin: 0; }
.total-inner-br { padding: 18px; }
.total-row-br { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.total-label-br { font-size: .75rem; color: #64748B; }
.total-value-br { font-size: .85rem; font-weight: 700; color: #1A1D23; }
.main-total-br { margin-top: 12px; padding-top: 12px; border-top: 2px solid #FFFBEB; }
.label-main-br { font-size: .8rem; font-weight: 800; color: #D97706; }
.amount-br { font-size: 1.25rem; font-weight: 900; color: #000; }

.info-billing-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.billing-pill { padding: 4px 10px; border-radius: 100px; font-size: .74rem; font-weight: 800; }
.billing-pill.billed { background: #ECFDF5; color: #059669; }
.billing-pill.unbilled { background: #FFFBEB; color: #D97706; }
.billing-link { font-size: .88rem; font-weight: 700; color: #059669; text-decoration: none; }
.billing-link:hover { text-decoration: underline; }
.text-muted { color: var(--c-muted); }
</style>

