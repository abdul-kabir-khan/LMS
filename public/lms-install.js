if (window.isSecureContext && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register('/lms-worker.js').catch(() => {
        console.warn('Offline mode is unavailable.')
    })
}
