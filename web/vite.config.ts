import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  server: {
    // O front chama "/api/..." e o Vite repassa para o Laravel (porta 8001; a 8000 é da clínica).
    // Para o navegador, front e API passam a ter a MESMA origem: o cookie de sessão vai
    // sozinho e não existe CORS. No deploy, o mesmo domínio serve os dois.
    proxy: {
      '/api': 'http://localhost:8001',
    },
  },
})
