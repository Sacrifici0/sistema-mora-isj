try {
  document.documentElement.classList.toggle('dark', localStorage.getItem('mora-theme') !== 'light')
} catch {
  // Sin almacenamiento disponible se conserva el tema oscuro inicial.
}
