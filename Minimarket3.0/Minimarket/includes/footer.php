        </main>
        
        <footer class="app-footer">
            <span>Minimarket A la Vuelta · Gestión comercial</span>
            <span><kbd>F2</kbd> Abrir punto de venta</span>
        </footer>
    </div>
</div>

<script src="assets/vendor/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/sweetalert2.all.min.js"></script>
<script>
const sidebar = document.getElementById('appSidebar');
const toggleBtn = document.getElementById('sidebarToggle');
const overlay = document.getElementById('sidebarOverlay');
function setSidebarOpen(open) {
    sidebar.classList.toggle('open', open);
    toggleBtn.setAttribute('aria-expanded', String(open));
    toggleBtn.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
    overlay.hidden = !open;
}
toggleBtn.addEventListener('click', () => setSidebarOpen(!sidebar.classList.contains('open')));
overlay.addEventListener('click', () => {
    setSidebarOpen(false);
    toggleBtn.focus();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebar.classList.contains('open')) overlay.click();
});

// Reloj en tiempo real
function updateLiveClock() {
    const clockEl = document.getElementById('currentDateTime');
    if (!clockEl) return;
    const now = new Date();
    const options = { 
        timeZone: 'America/Lima',
        weekday: 'short', 
        year: 'numeric', 
        month: 'short', 
        day: 'numeric',
        hour: '2-digit', 
        minute: '2-digit', 
        second: '2-digit' 
    };
    clockEl.textContent = now.toLocaleString('es-PE', options);
}
setInterval(updateLiveClock, 1000);
updateLiveClock();

// Atajos de teclado globales
document.addEventListener('keydown', (e) => {
    // F2: Ir al Punto de Venta
    if (e.key === 'F2') {
        e.preventDefault();
        const search = document.getElementById('posSearchInput');
        if (search) search.focus();
        else window.location.href = 'ventas.php';
    }
});

document.addEventListener('submit', async (event) => {
    const form = event.target.closest('.delete-record');
    if (!form) return;
    event.preventDefault();
    const result = await Swal.fire({
        title: '¿Eliminar este registro?',
        text: form.dataset.item,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#b42318',
        reverseButtons: true
    });
    if (result.isConfirmed) form.submit();
});
</script>

</body>
</html>
