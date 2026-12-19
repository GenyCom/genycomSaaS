<template>
  <div class="stock-list-view animate-fade-in">
    <Transition name="fade">
      <div v-if="loading" class="loading-overlay">
        <div class="loader-ring"><div></div><div></div><div></div><div></div></div>
        <p class="loading-label">Analyse de l'inventaire...</p>
      </div>
    </Transition>

    <div class="topbar">
      <div class="topbar-left">
        <div class="breadcrumb">
          <span class="breadcrumb-parent">Logistique</span>
          <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
          <span class="breadcrumb-current">État du Stock</span>
        </div>
      </div>
      <div class="topbar-actions">
        <button 
          v-if="auth.hasPermission('stock.initialisation_complete')" 
          class="btn-danger-custom" 
          @click="isFullInitModalOpen = true" 
          title="Initialisation complète du stock"
        >
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-9 9m9-9a9 9 0 0 0-9-9m9 9H3m9 9a9 9 0 0 1-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
          <span>Initialisation complète du stock</span>
        </button>
        <!-- Bouton Déconditionner / Vrac masqué temporairement
        <button 
          v-if="auth.hasPermission('stock.mouvement')" 
          class="btn-purple-custom" 
          @click="openDecondition(null)" 
          title="Déconditionner / Fractionner pour la vente au détail ou vrac"
        >
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="7.5 4.21 12 6.81 16.5 4.21"/><polyline points="7.5 19.79 7.5 14.6 3 12"/><polyline points="21 12 16.5 14.6 16.5 19.79"/></svg>
          <span>Déconditionner / Vrac</span>
        </button>
        -->
        <button class="btn-primary-custom" @click="exportCSV" title="Exporter en CSV">
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          <span>Exporter CSV</span>
        </button>
      </div>
    </div>

    <!-- Bannière Produits Non Initialisés -->
    <div v-if="uninitializedCount > 0" class="uninitialized-alert-banner">
      <div class="banner-left">
        <span class="banner-badge">💡 Nouveaux Produits</span>
        <div class="banner-text">
          Vous avez <strong>{{ uninitializedCount }} nouveau(x) produit(s)</strong> qui n'ont pas encore d'entrée en stock.
        </div>
      </div>
      <div class="banner-actions">
        <button v-if="auth.hasPermission('stock.mouvement')" class="btn-banner-primary" @click="isInitModalOpen = true">
          Initialiser Manuellement
        </button>
        <button class="btn-banner-secondary" @click="router.push('/bons-reception')">
          Via Bon de Réception
        </button>
      </div>
    </div>

    <div class="hero-header">
      <div class="hero-avatar stock-theme">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
      </div>
      <div class="hero-meta">
        <div class="hero-type-badge">
          <span class="dot"></span>
          Inventaire Temps Réel
        </div>
        <h1 class="hero-name">État des Stocks</h1>
        <p class="hero-sub">Vous suivez actuellement <strong>{{ totalItems }}</strong> référence(s) répartie(s) sur vos entrepôts.</p>
      </div>
      <div class="hero-kpis">
        <button class="hero-kpi-pill neutral" :class="{ active: selectedStatus === '' }" @click="setStatusFilter('')">
          <span class="kpi-num">{{ formatStockNumber(summary.total_physique) }}</span>
          <span class="kpi-lbl">Unités totales</span>
        </button>
        <button class="hero-kpi-pill warning" :class="{ active: selectedStatus === 'alerte' }" @click="setStatusFilter(selectedStatus === 'alerte' ? '' : 'alerte')">
          <span class="kpi-num">{{ summary.alerte_count }}</span>
          <span class="kpi-lbl">Sous seuil</span>
        </button>
        <button class="hero-kpi-pill danger" :class="{ active: selectedStatus === 'rupture' }" @click="setStatusFilter(selectedStatus === 'rupture' ? '' : 'rupture')">
          <span class="kpi-num">{{ summary.rupture_count }}</span>
          <span class="kpi-lbl">En rupture</span>
        </button>
      </div>
    </div>

    <div class="filters-card">
      <div class="search-wrapper">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input v-model="searchQuery" type="text" placeholder="Rechercher un produit par désignation, référence ou code-barres..." @input="onSearchInput" />
        <button v-if="searchQuery" class="clear-search-btn" @click="clearSearch" title="Effacer">×</button>
      </div>
      <div class="filter-controls">
        <select v-model="selectedWarehouse" class="warehouse-select" @change="onFilterChange">
          <option value="">Tous les entrepôts</option>
          <option v-for="e in entrepots" :key="e.id" :value="e.id">{{ e.nom }}</option>
        </select>
        <select v-model="selectedStatus" class="warehouse-select" @change="onFilterChange">
          <option value="">Tous les états</option>
          <option value="disponible">Disponible</option>
          <option value="alerte">Sous seuil</option>
          <option value="rupture">Rupture</option>
        </select>
        <select v-model="deletedFilter" class="warehouse-select" @change="onFilterChange" title="Filtrer selon le statut des produits">
          <option value="actifs">Produits actifs</option>
          <option value="supprimes">Produits supprimés</option>
          <option value="tous">Actifs + supprimés</option>
        </select>
        <select v-model="sortOrder" class="warehouse-select" @change="onFilterChange">
          <option value="id_desc">Plus récents</option>
          <option value="quantite_desc">Stock décroissant</option>
          <option value="quantite_asc">Stock croissant</option>
        </select>
        <select v-model.number="perPage" class="warehouse-select compact-select" @change="onFilterChange">
          <option :value="25">25 / page</option>
          <option :value="50">50 / page</option>
          <option :value="100">100 / page</option>
        </select>
      </div>
    </div>

    <div class="table-card">
      <div class="table-container-custom">
        <table class="saas-table">
          <thead>
            <tr>
              <th style="width: 34%">Désignation Produit</th>
              <th style="width: 15%">Entrepôt</th>
              <th style="width: 12%" class="text-right">Physique</th>
              <th style="width: 11%" class="text-right">Réservé</th>
              <th style="width: 12%" class="text-right">Disponible</th>
              <th style="width: 9%" class="text-center">État</th>
              <th style="width: 7%" class="text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in stock" :key="s.id" class="table-row" :class="{ 'row-deleted': isDeletedProduct(s) }">
              <td>
                <div class="product-info">
                  <div class="product-badges">
                    <span class="code-badge mono" :class="{ 'text-strike': isDeletedProduct(s) }">{{ s.produit?.reference }}</span>
                    <span v-if="isDeletedProduct(s)" class="deleted-badge">Supprimé</span>
                  </div>
                  <div class="product-name" :class="{ 'text-strike': isDeletedProduct(s) }">{{ s.produit?.designation }}</div>
                </div>
              </td>
              <td>
                <div class="warehouse-tag" :class="{ 'text-strike': isDeletedProduct(s) }">{{ s.entrepot?.nom || 'Dépôt Inconnu' }}</div>
              </td>
              <td class="text-right">
                <span class="amount-cell" :class="{ 'text-strike': isDeletedProduct(s) }">{{ formatStockNumber(s.quantite_physique) }} <small class="text-muted">{{ s.produit?.unite || '' }}</small></span>
              </td>
              <td class="text-right">
                <span class="amount-cell text-muted" :class="{ 'text-strike': isDeletedProduct(s) }">{{ formatStockNumber(s.quantite_reservee) }}</span>
              </td>
              <td class="text-right">
                <div class="amount-cell" :class="{'text-danger font-black': s.quantite_disponible <= 0, 'text-accent': s.quantite_disponible > 0, 'text-strike': isDeletedProduct(s)}">
                  {{ formatStockNumber(s.quantite_disponible) }} <small class="text-muted">{{ s.produit?.unite || '' }}</small>
                </div>
              </td>
              <td class="text-center">
                <span class="status-pill-dynamic" :class="getStatusClass(s)">
                  {{ getStatusLabel(s) }}
                </span>
              </td>
              <td class="text-right">
                <div class="actions-group">
                    <button
                      class="action-btn"
                      :disabled="isDeletedProduct(s)"
                      :title="isDeletedProduct(s) ? 'Produit supprimé (consultation uniquement)' : 'Ajuster le stock'"
                      @click="openAction(s, 'adjust')"
                    >
                      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </button>
                    <button class="action-btn" title="Historique des mouvements" @click="openHistory(s)">
                      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    </button>
                    <!-- Action Déconditionner masquée temporairement
                    <button class="action-btn" title="Déconditionner / Fractionner en vrac" @click="openDecondition(s)">
                      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="7.5 4.21 12 6.81 16.5 4.21"/><polyline points="7.5 19.79 7.5 14.6 3 12"/><polyline points="21 12 16.5 14.6 16.5 19.79"/></svg>
                    </button>
                    -->
                    <button
                      class="action-btn"
                      :disabled="isDeletedProduct(s)"
                      :title="isDeletedProduct(s) ? 'Produit supprimé (consultation uniquement)' : 'Transférer'"
                      @click="openAction(s, 'transfer')"
                    >
                      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
                    </button>
                </div>
              </td>
            </tr>
            <tr v-if="stock.length === 0 && !loading">
              <td colspan="7" class="empty-row">
                <div class="empty-content">
                  <p>Aucun produit ne correspond à votre recherche ou l'inventaire est vide.</p>
                </div>
              </td>
            </tr>
          </tbody>
          <tfoot v-if="stock.length > 0">
            <tr class="table-footer">
              <td colspan="2" class="text-right font-bold">
                {{ totalPages > 1 ? `TOTAUX (Page ${currentPage}/${totalPages})` : 'TOTAUX' }}
              </td>
              <td class="text-right font-bold">{{ formatStockNumber(totals.physique) }}</td>
              <td class="text-right font-bold text-muted">{{ formatStockNumber(totals.reservee) }}</td>
              <td class="text-right font-bold text-accent">{{ formatStockNumber(totals.disponible) }}</td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
        </table>
      </div>

      <div v-if="totalPages > 1 || totalItems > 0" class="pagination-bar">
        <span class="pagination-info">
          Affichage de <strong>{{ stock.length }}</strong> sur <strong>{{ totalItems }}</strong> référence(s)
        </span>
        <div v-if="totalPages > 1" class="pagination-controls">
          <button class="page-btn" :disabled="currentPage <= 1" @click="changePage(currentPage - 1)">Précédent</button>
          <button
            v-for="p in visiblePages"
            :key="p"
            class="page-link"
            :class="{ active: p === currentPage, ellipsis: p === '...' }"
            :disabled="p === '...'"
            @click="p !== '...' && changePage(p)"
          >
            {{ p }}
          </button>
          <button class="page-btn" :disabled="currentPage >= totalPages" @click="changePage(currentPage + 1)">Suivant</button>
        </div>
      </div>
    </div>

    <StockActionModal
      :is-open="isModalOpen"
      :mode="modalMode"
      :produit="selectedStock"
      :current-entrepot="selectedStock?.entrepot"
      :entrepots="entrepots"
      @close="isModalOpen = false"
      @success="fetchData"
    />

    <StockHistoryModal
      :is-open="isHistoryOpen"
      :stock-id="selectedStockId"
      @close="isHistoryOpen = false"
    />

    <StockInitModal
      :is-open="isInitModalOpen"
      :entrepots="entrepots"
      @close="isInitModalOpen = false"
      @success="fetchData"
    />

    <StockFullInitModal
      :is-open="isFullInitModalOpen"
      :entrepots="entrepots"
      @close="isFullInitModalOpen = false"
      @success="fetchData"
    />

    <StockDeconditionModal
      :is-open="isDeconditionModalOpen"
      :preselected-product="preselectedDeconditionProduct"
      :entrepots="entrepots"
      @close="isDeconditionModalOpen = false"
      @success="fetchData"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import api from '../../services/api'
import { toast } from '../../services/toastService'
import StockActionModal from './StockActionModal.vue'
import StockHistoryModal from './StockHistoryModal.vue'
import StockInitModal from './StockInitModal.vue'
import StockFullInitModal from './StockFullInitModal.vue'
import StockDeconditionModal from './StockDeconditionModal.vue'

const router = useRouter()
const auth = useAuthStore()

const stock = ref([])
const entrepots = ref([])
const uninitializedCount = ref(0)
const loading = ref(true)
const searchQuery = ref('')
const selectedWarehouse = ref('')
const selectedStatus = ref('')
const deletedFilter = ref('actifs')
const sortOrder = ref('id_desc')
const currentPage = ref(1)
const perPage = ref(25)
const totalItems = ref(0)
const totalPages = ref(1)
const summary = ref({
  total_physique: 0,
  rupture_count: 0,
  alerte_count: 0,
})
let searchTimer = null

// Modal state
const isModalOpen = ref(false)
const isHistoryOpen = ref(false)
const isInitModalOpen = ref(false)
const isFullInitModalOpen = ref(false)
const isDeconditionModalOpen = ref(false)
const preselectedDeconditionProduct = ref(null)
const modalMode = ref('adjust')
const selectedStock = ref(null)
const selectedStockId = ref(null)

const visiblePages = computed(() => {
  const total = totalPages.value
  const current = currentPage.value
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1)
  const pages = [1]
  if (current > 3) pages.push('...')
  for (let p = Math.max(2, current - 1); p <= Math.min(total - 1, current + 1); p++) {
    pages.push(p)
  }
  if (current < total - 2) pages.push('...')
  pages.push(total)
  return pages
})

const totals = computed(() => {
  return stock.value.reduce((acc, curr) => {
    acc.physique += (parseFloat(curr.quantite_physique) || 0)
    acc.reservee += (parseFloat(curr.quantite_reservee) || 0)
    acc.disponible += (parseFloat(curr.quantite_disponible) || 0)
    return acc
  }, { physique: 0, reservee: 0, disponible: 0 })
})

const buildStockParams = (override = {}) => {
  const [sortBy, sortDir] = sortOrder.value.split('_')
  return {
    page: currentPage.value,
    per_page: perPage.value,
    search: searchQuery.value.trim() || undefined,
    entrepot_id: selectedWarehouse.value || undefined,
    statut: selectedStatus.value || undefined,
    deleted_filter: deletedFilter.value,
    sort_by: sortBy,
    sort_dir: sortDir,
    ...override
  }
}

const fetchData = async () => {
  loading.value = true
  try {
    const [stockRes, entrepotsRes, uninitRes] = await Promise.all([
      api.get('/stock', { params: buildStockParams() }),
      api.get('/parametrage/referentiels/entrepots'),
      api.get('/stock/uninitialized-products').catch(() => ({ data: { total: 0 } }))
    ])
    stock.value = stockRes.data.data || stockRes.data || []
    totalItems.value = stockRes.data.total ?? stock.value.length
    totalPages.value = stockRes.data.last_page ?? 1
    currentPage.value = stockRes.data.current_page ?? 1
    if (stockRes.data.summary) {
      summary.value = stockRes.data.summary
    }
    entrepots.value = entrepotsRes.data?.data || entrepotsRes.data || []
    uninitializedCount.value = uninitRes.data?.total || 0
  } catch (error) {
    console.error('Erreur inventaire:', error)
    toast.error('Impossible de charger le stock.')
  } finally {
    loading.value = false
  }
}

const onSearchInput = () => {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    currentPage.value = 1
    fetchData()
  }, 300)
}

const clearSearch = () => {
  searchQuery.value = ''
  currentPage.value = 1
  fetchData()
}

const onFilterChange = () => {
  currentPage.value = 1
  fetchData()
}

const setStatusFilter = (status) => {
  selectedStatus.value = status
  currentPage.value = 1
  fetchData()
}

const changePage = (p) => {
  if (p < 1 || p > totalPages.value || p === currentPage.value) return
  currentPage.value = p
  fetchData()
}

const exportCSV = async () => {
  if (totalItems.value === 0) {
    toast.error('Aucune donnée à exporter.')
    return
  }

  let rowsToExport = stock.value
  if (totalPages.value > 1) {
    try {
      const res = await api.get('/stock', { params: buildStockParams({ page: 1, per_page: 1000 }) })
      rowsToExport = res.data.data || stock.value
    } catch {
      rowsToExport = stock.value
    }
  }

  const headers = ['Référence', 'Désignation', 'Statut Produit', 'Entrepôt', 'Physique', 'Réservé', 'Disponible', 'État']
  
  const escapeCSV = (val) => {
    if (val === null || val === undefined) return '';
    const str = String(val);
    if (str.includes(',') || str.includes('"') || str.includes('\n')) {
      return `"${str.replace(/"/g, '""')}"`;
    }
    return str;
  };

  const rows = rowsToExport.map(s => [
    escapeCSV(s.produit?.reference),
    escapeCSV(s.produit?.designation),
    isDeletedProduct(s) ? 'Supprimé' : 'Actif',
    escapeCSV(s.entrepot?.nom),
    s.quantite_physique,
    s.quantite_reservee,
    s.quantite_disponible,
    getStatusLabel(s)
  ])

  // Ajout du BOM pour Excel
  const csvContent = "\uFEFF" + headers.join(",") + "\n" + rows.map(e => e.join(",")).join("\n");
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  
  const link = document.createElement("a");
  link.setAttribute("href", url);
  link.setAttribute("download", `etat_stock_${new Date().toISOString().slice(0,10)}.csv`);
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
}

const formatStockNumber = (val) => {
  const num = parseFloat(val)
  if (isNaN(num)) return '0'
  return num % 1 === 0 ? num.toString() : num.toFixed(3).replace(/\.?0+$/, '')
}

const isDeletedProduct = (s) => Boolean(s?.produit?.deleted_at)

const openAction = (item, mode) => {
  if (isDeletedProduct(item)) return
  selectedStock.value = item
  modalMode.value = mode
  isModalOpen.value = true
}

const openDecondition = (item = null) => {
  preselectedDeconditionProduct.value = item?.produit || item || null
  isDeconditionModalOpen.value = true
}

const openHistory = (item) => {
  selectedStockId.value = item.id
  isHistoryOpen.value = true
}

const getStatusClass = (s) => {
  const qty = s.quantite_disponible
  const threshold = s.produit?.seuil_alerte || 0
  if (qty <= 0) return 'status-danger'
  if (qty <= threshold) return 'status-warning'
  return 'status-success'
}

const getStatusLabel = (s) => {
  const qty = s.quantite_disponible
  const threshold = s.produit?.seuil_alerte || 0
  if (qty <= 0) return 'RUPTURE'
  if (qty <= threshold) return 'SOUS SEUIL'
  return 'DISPONIBLE'
}

onMounted(fetchData)
</script>

<style scoped>
/* ─── Design Tokens (Teal / Stock) ─── */
.stock-list-view {
  --c-bg: #F7F8FA; --c-surface: #FFFFFF; --c-border: #E8EAEE;
  --c-text: #1A1D23; --c-muted: #6B7280; --c-accent: #0D9488;
  --c-accent-bg: #F0FDFA;
  padding: 12px 28px 48px; background: var(--c-bg); min-height: 100vh; 
}

/* ─── Topbar ─── */
.topbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.breadcrumb { display: flex; align-items: center; gap: 8px; font-size: .85rem; }
.breadcrumb-parent { color: var(--c-muted); font-weight: 500; }
.breadcrumb-current { color: var(--c-text); font-weight: 700; }

.topbar-actions { display: flex; gap: 12px; }
.btn-primary-custom, .btn-secondary-custom, .btn-danger-custom {
  display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px;
  border-radius: 8px; font-size: .85rem; font-weight: 600; text-decoration: none; cursor: pointer;
  transition: all .2s; outline: none; border: 1.5px solid transparent;
}
.btn-danger-custom { background: #DC2626; color: #fff; box-shadow: 0 4px 12px rgba(220, 38, 38, 0.25); }
.btn-danger-custom:hover { background: #B91C1C; transform: translateY(-1px); }
.btn-primary-custom { background: var(--c-accent); color: #fff; box-shadow: 0 4px 12px rgba(13, 148, 136, 0.2); }
.btn-primary-custom:hover { background: #0F766E; transform: translateY(-1px); }
.btn-purple-custom {
  display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px;
  border-radius: 8px; font-size: .85rem; font-weight: 600; text-decoration: none; cursor: pointer;
  transition: all .2s; outline: none; border: 1.5px solid transparent;
  background: #8B5CF6; color: #fff; box-shadow: 0 4px 12px rgba(139, 92, 246, 0.25);
}
.btn-purple-custom:hover { background: #7C3AED; transform: translateY(-1px); box-shadow: 0 6px 16px rgba(139, 92, 246, 0.35); }
.btn-secondary-custom { background: #fff; color: var(--c-text); border-color: var(--c-border); box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
.btn-secondary-custom:hover { background: #F9FAFB; border-color: #D1D5DB; }

/* ─── Hero Header ─── */
.hero-header {
  display: flex; align-items: center; gap: 20px; background: #fff;
  padding: 16px 24px; border-radius: 16px; border: 1px solid var(--c-border);
  margin-bottom: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.06); flex-wrap: wrap;
}
.hero-meta { flex: 1; min-width: 240px; }
.hero-kpis { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.hero-kpi-pill {
  display: flex; flex-direction: column; align-items: flex-start; gap: 2px;
  padding: 8px 14px; border-radius: 12px; border: 1.5px solid var(--c-border);
  background: #F8FAFC; cursor: pointer; transition: all .15s; min-width: 108px;
}
.hero-kpi-pill:hover { transform: translateY(-1px); }
.hero-kpi-pill .kpi-num { font-family: 'JetBrains Mono', monospace; font-size: 1.05rem; font-weight: 800; color: var(--c-text); }
.hero-kpi-pill .kpi-lbl { font-size: .68rem; font-weight: 700; text-transform: uppercase; color: var(--c-muted); }
.hero-kpi-pill.neutral.active { background: #F0FDFA; border-color: #0D9488; }
.hero-kpi-pill.neutral.active .kpi-num { color: #0F766E; }
.hero-kpi-pill.warning { background: #FFFBEB; border-color: #FDE68A; }
.hero-kpi-pill.warning .kpi-num { color: #B45309; }
.hero-kpi-pill.warning.active { border-color: #D97706; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15); }
.hero-kpi-pill.danger { background: #FEF2F2; border-color: #FECACA; }
.hero-kpi-pill.danger .kpi-num { color: #DC2626; }
.hero-kpi-pill.danger.active { border-color: #DC2626; box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15); }
.stock-theme { background: linear-gradient(135deg, #0D9488, #0F766E); color: #fff; }
.hero-avatar { width: 52px; height: 52px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-weight: 800; }
.hero-name { font-size: 1.4rem; font-weight: 800; margin: 0; color: var(--c-text); }
.hero-type-badge { font-size: .65rem; font-weight: 700; text-transform: uppercase; color: var(--c-accent); margin-bottom: 4px; display: flex; align-items: center; gap: 5px; }
.hero-type-badge .dot { width: 6px; height: 6px; background: var(--c-accent); border-radius: 50%; }
.hero-sub { color: var(--c-muted); margin-top: 2px; }

/* ─── Filters ─── */
.filters-card {
  display: flex; align-items: center; gap: 12px; background: #fff;
  padding: 12px 16px; border-radius: 12px; border: 1px solid var(--c-border);
  margin-bottom: 20px; box-shadow: 0 1px 3px rgba(0,0,0,.06); flex-wrap: wrap;
}
.search-wrapper {
  flex: 1; min-width: 240px; display: flex; align-items: center; gap: 12px; background: var(--c-bg);
  padding: 0 14px; border-radius: 8px; color: var(--c-muted);
}
.search-wrapper input { flex: 1; padding: 11px 0; border: none; background: transparent; outline: none; font-size: .9rem; color: var(--c-text); }
.clear-search-btn { background: none; border: none; color: #94A3B8; font-size: 1.2rem; line-height: 1; cursor: pointer; padding: 2px 4px; }
.clear-search-btn:hover { color: var(--c-text); }
.filter-controls { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.warehouse-select {
  padding: 10px 14px; border-radius: 8px;
  border: 1.5px solid var(--c-border); background: #fff;
  font-size: .85rem; font-weight: 600; color: var(--c-text);
  outline: none; transition: all 0.2s; cursor: pointer;
}
.compact-select { width: auto; }
.warehouse-select:focus { border-color: var(--c-accent); box-shadow: 0 0 0 3px var(--c-accent-bg); }

/* ─── Table ─── */
.table-card { background: #fff; border: 1px solid var(--c-border); border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.06); overflow: hidden; }
.saas-table { width: 100%; border-collapse: collapse; text-align: left; }
.saas-table th { background: #F9FAFB; padding: 14px 20px; font-size: .72rem; font-weight: 700; text-transform: uppercase; color: var(--c-muted); border-bottom: 1px solid var(--c-border); }
.saas-table td { padding: 16px 20px; border-bottom: 1px solid var(--c-border); vertical-align: middle; color: var(--c-text); font-size: 0.9rem;}
.table-row:hover { background: #F9FAFB; }
.table-row.row-deleted { background: #FAFAFA; opacity: 0.72; }
.table-row.row-deleted:hover { background: #F3F4F6; }
.text-strike { text-decoration: line-through; text-decoration-thickness: 1.5px; }
.product-badges { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.deleted-badge {
  font-size: .65rem; font-weight: 800; text-transform: uppercase;
  color: #991B1B; background: #FEE2E2; border: 1px solid #FECACA;
  padding: 2px 7px; border-radius: 999px; letter-spacing: .02em;
}

.table-footer { background: #F8FAFC; border-top: 2px solid var(--c-border); }
.table-footer td { padding: 14px 20px; font-size: 0.95rem; color: var(--c-text); }
.font-bold { font-weight: 800; }

.product-info { display: flex; flex-direction: column; gap: 4px; }
.product-name { font-size: .95rem; font-weight: 700; color: var(--c-text); }
.code-badge { font-family: 'JetBrains Mono', monospace; font-size: .72rem; font-weight: 700; color: var(--c-accent); background: var(--c-accent-bg); padding: 4px 8px; border-radius: 6px; width: fit-content; text-transform: uppercase; }
.warehouse-tag { font-size: .75rem; font-weight: 600; color: #64748B; background: #F1F5F9; padding: 4px 10px; border-radius: 6px; width: fit-content; border: 1px solid #E2E8F0; }

.amount-cell { font-size: .95rem; font-weight: 800; font-family: 'JetBrains Mono', monospace; }
.text-muted { color: var(--c-muted); }
.text-danger { color: #DC2626 !important; }
.text-accent { color: var(--c-accent); }
.font-black { font-weight: 900 !important; }

.status-pill-dynamic { 
  display: inline-block; padding: 4px 12px; border-radius: 100px; 
  font-size: .72rem; font-weight: 800; text-transform: uppercase;
}
.status-success { background: #DCFCE7; color: #166534; }
.status-warning { background: #FFEDD5; color: #9A3412; }
.status-danger { background: #FEE2E2; color: #991B1B; }

.actions-group { display: flex; gap: 8px; justify-content: flex-end; }
/* Correction de la classe action-btn au lieu de btn-icon */
.action-btn { width: 32px; height: 32px; border-radius: 8px; border: 1.5px solid var(--c-border); background: #fff; display: flex; align-items: center; justify-content: center; cursor: pointer; color: var(--c-muted); transition: all .2s; }
.action-btn:hover:not(:disabled) { color: var(--c-accent); border-color: var(--c-accent); background: var(--c-accent-bg); }
.action-btn:disabled { opacity: 0.35; cursor: not-allowed; }

.text-right { text-align: right; }
.text-center { text-align: center; }
.empty-row { padding: 60px 0 !important; text-align: center; color: var(--c-muted); }

/* ─── Loader ─── */
.loading-overlay { position: fixed; inset: 0; background: rgba(255,255,255,0.7); z-index: 100; display: flex; flex-direction: column; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
.loader-ring { width: 40px; height: 40px; position: relative; }
.loader-ring div { position: absolute; width: 32px; height: 32px; border: 3px solid transparent; border-top-color: var(--c-accent); border-radius: 50%; animation: spin 1s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }

/* ─── Uninitialized Alert Banner ─── */
.uninitialized-alert-banner {
  display: flex; align-items: center; justify-content: space-between; gap: 16px;
  background: #F0FDFA; border: 1.5px solid #99F6E4; border-radius: 14px;
  padding: 14px 20px; margin-bottom: 16px; box-shadow: 0 2px 8px rgba(13, 148, 136, 0.08);
}
.banner-left { display: flex; align-items: center; gap: 12px; }
.banner-badge { font-size: 0.72rem; font-weight: 800; color: #0F766E; background: #CCFBF1; padding: 4px 10px; border-radius: 100px; text-transform: uppercase; }
.banner-text { font-size: 0.88rem; color: #134E4A; }
.banner-actions { display: flex; gap: 10px; }
.btn-banner-primary {
  background: #0D9488; color: #fff; border: none; padding: 8px 16px; border-radius: 8px;
  font-size: 0.82rem; font-weight: 700; cursor: pointer; transition: background 0.2s;
}
.btn-banner-primary:hover { background: #0F766E; }
.btn-banner-secondary {
  background: #fff; color: #0F766E; border: 1.5px solid #99F6E4; padding: 8px 14px;
  border-radius: 8px; font-size: 0.82rem; font-weight: 700; cursor: pointer; transition: background 0.2s;
}
.btn-banner-secondary:hover { background: #E6FFFA; }

/* ─── Pagination ─── */
.pagination-bar {
  display: flex; align-items: center; justify-content: space-between; gap: 16px;
  padding: 14px 20px; border-top: 1px solid var(--c-border); background: #FAFBFC; flex-wrap: wrap;
}
.pagination-info { font-size: .82rem; color: var(--c-muted); }
.pagination-controls { display: flex; align-items: center; gap: 6px; }
.page-btn {
  padding: 6px 12px; border-radius: 8px; border: 1.5px solid var(--c-border);
  background: #fff; font-size: .82rem; font-weight: 600; color: var(--c-text); cursor: pointer; transition: all .15s;
}
.page-btn:hover:not(:disabled) { border-color: var(--c-accent); color: var(--c-accent); }
.page-btn:disabled { opacity: .45; cursor: not-allowed; }
.page-link {
  min-width: 34px; height: 34px; padding: 0 8px; display: flex; align-items: center; justify-content: center;
  border-radius: 8px; border: 1.5px solid var(--c-border); background: #fff; font-size: .82rem; font-weight: 700;
  color: var(--c-muted); cursor: pointer; transition: all .15s;
}
.page-link:hover:not(:disabled):not(.active) { border-color: var(--c-accent); color: var(--c-accent); }
.page-link.active { background: var(--c-accent); color: #fff; border-color: var(--c-accent); }
.page-link.ellipsis { border: none; background: transparent; cursor: default; }
</style>