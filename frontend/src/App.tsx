import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { AuthProvider, useAuth } from '@/auth/AuthContext'
import Layout from '@/components/Layout'
import Auditoria from '@/pages/Auditoria'
import CierreCaja from '@/pages/CierreCaja'
import CambiarPassword from '@/pages/CambiarPassword'
import Importar from '@/pages/Importar'
import Inicio from '@/pages/Inicio'
import Login from '@/pages/Login'
import RecuperarPassword from '@/pages/RecuperarPassword'
import Perfiles from '@/pages/Perfiles'
import ResumenTesoreria from '@/pages/ResumenTesoreria'
import FlujoCaja from '@/pages/FlujoCaja'
import PagosObservados from '@/pages/PagosObservados'
import { Alertas } from '@/pages/Alertas'
import { ConciliacionNtv } from '@/pages/ConciliacionNtv'
import { Spinner } from '@/components/Cargando'
import Calendario from '@/pages/Calendario'
import Cronograma from '@/pages/Cronograma'
import EstadoResultados from '@/pages/EstadoResultados'
import CrucesTesoreria from '@/pages/CrucesTesoreria'
import CierreContable from '@/pages/CierreContable'
import FlujoEfectivo from '@/pages/FlujoEfectivo'
import SituacionFinanciera from '@/pages/SituacionFinanciera'
import ProgramacionPagos from '@/pages/ProgramacionPagos'
import Antiguedad from '@/pages/Antiguedad'
import CalendarioObligaciones from '@/pages/CalendarioObligaciones'
import Inteligencia from '@/pages/Inteligencia'
import Reportes from '@/pages/Reportes'
import InformeEjecutivo from '@/pages/InformeEjecutivo'
import Procesos from '@/pages/Procesos'
import Presupuestos from '@/pages/Presupuestos'
import Vinculadas from '@/pages/Vinculadas'
import Legal from '@/pages/Legal'
import RecursosHumanos from '@/pages/RecursosHumanos'
import Tributario from '@/pages/Tributario'
import Conciliacion from '@/pages/Conciliacion'
import Registros from '@/pages/Registros'
import Usuarios from '@/pages/Usuarios'
import RentabilidadEmpresa from '@/pages/RentabilidadEmpresa'

function Protegida() {
  const { user, cargando } = useAuth()
  if (cargando) return <Spinner className="min-h-screen" />
  if (!user) return <Navigate to="/login" replace />
  if (user.debe_cambiar_password) return <CambiarPassword />
  return <Layout />
}

function SoloGerencia({ children }: { children: React.ReactNode }) {
  const { user } = useAuth()
  return user?.role === 'gerencia' ? <>{children}</> : <Navigate to="/" replace />
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/login" element={<Login />} />
          <Route path="/recuperar" element={<RecuperarPassword />} />
          <Route element={<Protegida />}>
            <Route index element={<Inicio />} />
            <Route path="rentabilidad" element={<SoloGerencia><RentabilidadEmpresa /></SoloGerencia>} />
            <Route path="rentabilidad/:empresa" element={<SoloGerencia><RentabilidadEmpresa /></SoloGerencia>} />
            <Route path="r/:recurso" element={<Registros />} />
            <Route path="tesoreria" element={<ResumenTesoreria />} />
            <Route path="tesoreria/ntv" element={<ConciliacionNtv />} />
            <Route path="alertas" element={<Alertas />} />
            <Route path="tesoreria/observados" element={<PagosObservados />} />
            <Route path="tesoreria/antiguedad" element={<Antiguedad />} />
            <Route path="tesoreria/prestamos/:id" element={<Cronograma />} />
            <Route path="contabilidad/cruces" element={<CrucesTesoreria />} />
            <Route path="contabilidad/cierre" element={<CierreContable />} />
            <Route path="tributario" element={<Tributario />} />
        <Route path="recursos-humanos" element={<RecursosHumanos />} />
        <Route path="legal" element={<Legal />} />
        <Route path="vinculadas" element={<Vinculadas />} />
        <Route path="presupuestos" element={<Presupuestos />} />
        <Route path="procesos" element={<Procesos />} />
        <Route path="calendario" element={<CalendarioObligaciones />} />
        <Route path="reportes" element={<Reportes />} />
        <Route path="informe-ejecutivo" element={<InformeEjecutivo />} />
        <Route path="inteligencia" element={<Inteligencia />} />
            <Route path="contabilidad/flujo" element={<FlujoEfectivo />} />
            <Route path="contabilidad/situacion" element={<SituacionFinanciera />} />
            <Route path="contabilidad/resultados" element={<EstadoResultados />} />
            <Route path="tesoreria/calendario" element={<Calendario />} />
            <Route path="tesoreria/programacion" element={<ProgramacionPagos />} />
            <Route path="tesoreria/conciliacion" element={<Conciliacion />} />
            <Route path="tesoreria/flujo" element={<FlujoCaja />} />
            <Route path="tesoreria/cierre" element={<CierreCaja />} />
            <Route path="importar" element={<Importar />} />
            <Route path="clave" element={<CambiarPassword />} />
            <Route path="usuarios" element={<SoloGerencia><Usuarios /></SoloGerencia>} />
            <Route path="perfiles" element={<SoloGerencia><Perfiles /></SoloGerencia>} />
            <Route path="auditoria" element={<SoloGerencia><Auditoria /></SoloGerencia>} />
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}
