/**
 * NutriIA — Progreso de la elaboración del plan y del menú (SweetAlert2).
 *
 * Mientras el sistema calcula el plan o la IA propone el menú, muestra:
 *   - los pasos del proceso, con barra de progreso;
 *   - datos breves sobre nutrición en México y sobre cómo trabaja la IA en NutriIA.
 *
 * Uso desde Livewire (ver LEEME):
 *   botón:    x-on:click="$dispatch('plan-progress:start', { tipo: 'menu' })" wire:click="generarMenu"
 *   en PHP:   $this->dispatch('plan-progress:done', message: 'Menú listo para tu revisión', url: route(...));
 *             $this->dispatch('plan-progress:error', message: 'La IA no respondió. Intenta de nuevo.');
 */
import Swal from 'sweetalert2';

// Pasos de cada proceso. `ms` es cuánto dura aproximadamente el paso;
// `espera: true` marca el paso que depende del servidor o de la IA (no avanza solo).
export const PROCESOS = {
    plan: {
        titulo: 'Elaborando el plan de alimentación',
        exito: 'Plan listo',
        pasos: [
            { texto: 'Calculando el gasto energético (Mifflin-St Jeor)', ms: 900 },
            { texto: 'Distribuyendo proteínas, grasas e hidratos', ms: 900 },
            { texto: 'Repartiendo los equivalentes del SMAE por tiempo de comida', ms: 900, espera: true },
            { texto: 'Verificando que el plan cuadre con la meta', ms: 600 },
        ],
    },
    platillos: {
        titulo: 'Armando el plan con platillos',
        exito: 'Plan y menú listos',
        pasos: [
            { texto: 'Guardando el plan por equivalentes', ms: 700 },
            { texto: 'Eligiendo platillos de Mérida que cubren cada tiempo de comida', ms: 900, espera: true },
            { texto: 'Completando con alimentos del SMAE y respetando exclusiones', ms: 700 },
            { texto: 'Verificando que el menú sume lo mismo que el plan', ms: 600 },
        ],
    },
    menu: {
        titulo: 'Preparando el menú con IA',
        exito: 'Menú listo para tu revisión',
        pasos: [
            { texto: 'Reuniendo el plan y los alimentos permitidos', ms: 1200 },
            { texto: 'Excluyendo alergias y alimentos que el paciente no come', ms: 1200 },
            { texto: 'La IA está proponiendo el menú', ms: 6000, espera: true },
            { texto: 'Validando cada porción contra el SMAE', ms: 900 },
        ],
    },
};

// Datos verificables. Fuentes: Ensanut 2022 (INSP), SMAE 4.ª ed. y resultados propios de NutriIA.
export const DATOS = [
    { tema: 'Nutrición', texto: 'El 75.2 % de los adultos en México vive con sobrepeso u obesidad.', fuente: 'Ensanut 2022' },
    { tema: 'Nutrición', texto: 'El 18.3 % de los adultos en México tiene diabetes y otro 22.1 % tiene prediabetes.', fuente: 'Ensanut 2022' },
    { tema: 'Nutrición', texto: 'Casi la mitad de los adultos en México (47.8 %) vive con hipertensión arterial.', fuente: 'Ensanut 2022' },
    { tema: 'SMAE', texto: 'Un equivalente de verduras aporta en promedio 25 kcal; uno de leguminosas, 120 kcal y 8 g de proteína.', fuente: 'SMAE, 4.ª ed.' },
    { tema: 'SMAE', texto: 'Los alimentos de un mismo grupo del SMAE se pueden intercambiar porque aportan energía y nutrimentos similares.', fuente: 'SMAE, 4.ª ed.' },
    { tema: 'Cálculo', texto: 'La ecuación de Mifflin-St Jeor (1990) es una de las más usadas para estimar el gasto energético en reposo.', fuente: 'Mifflin et al., 1990' },
    { tema: 'IA', texto: 'En NutriIA la IA no calcula: elige alimentos del catálogo y el sistema verifica cada porción contra tu plan.', fuente: 'NutriIA' },
    { tema: 'IA', texto: 'Los modelos de lenguaje pueden inventar datos; por eso aquí solo pueden elegir alimentos de una lista cerrada del SMAE.', fuente: 'NutriIA' },
    { tema: 'IA', texto: 'En la prueba de concepto, 20 de 20 menús generados fueron válidos a la primera.', fuente: 'NutriIA, sprint 1' },
    { tema: 'IA', texto: 'A 11 de 12 nutriólogos encuestados les preocupa que la IA se equivoque: por eso tú apruebas cada menú.', fuente: 'Encuesta NutriIA, 2026' },
    { tema: 'IA', texto: 'Las alergias del expediente se quitan de la lista antes de que la IA la vea.', fuente: 'NutriIA' },
];

const CAMBIO_DATO_MS = 3000;
const DURACION_MINIMA_MS = 2500;

let estado = null;

function estilos() {
    if (document.getElementById('np-estilos')) return;
    const css = document.createElement('style');
    css.id = 'np-estilos';
    css.textContent = `
      .np { text-align: left; font-size: .95rem; }
      .np-barra { height: 8px; border-radius: 999px; background: rgba(5,150,105,.15); overflow: hidden; margin: .25rem 0 1rem; }
      .np-relleno { height: 100%; width: 0; background: #059669; border-radius: 999px; transition: width .5s ease; }
      .np-pasos { list-style: none; margin: 0 0 1rem; padding: 0; display: grid; gap: .45rem; }
      .np-paso { display: flex; align-items: center; gap: .6rem; opacity: .45; transition: opacity .3s; }
      .np-paso[data-estado="activo"], .np-paso[data-estado="hecho"] { opacity: 1; }
      .np-icono { flex: none; width: 1.25rem; height: 1.25rem; border-radius: 999px; border: 2px solid currentColor;
                  display: grid; place-items: center; font-size: .75rem; line-height: 1; opacity: .6; }
      .np-paso[data-estado="activo"] .np-icono { border-color: #059669; border-top-color: transparent; opacity: 1; animation: np-giro .8s linear infinite; }
      .np-paso[data-estado="hecho"] .np-icono { background: #059669; border-color: #059669; color: #fff; opacity: 1; }
      .np-dato { border-radius: .75rem; padding: .85rem 1rem; background: rgba(5,150,105,.08); border: 1px solid rgba(5,150,105,.25); min-height: 5.5rem; }
      .np-dato-tema { font-size: .7rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #059669; }
      .np-dato-texto { margin: .3rem 0 .25rem; transition: opacity .35s; }
      .np-dato-fuente { font-size: .75rem; opacity: .65; }
      .np-oculto { opacity: 0; }
      @keyframes np-giro { to { transform: rotate(360deg); } }
      @media (prefers-reduced-motion: reduce) {
        .np-relleno, .np-dato-texto, .np-paso { transition: none; }
        .np-paso[data-estado="activo"] .np-icono { animation: none; border-top-color: #059669; }
      }
    `;
    document.head.appendChild(css);
}

function html(proceso) {
    const pasos = proceso.pasos
        .map((p, i) => `<li class="np-paso" data-paso="${i}" data-estado="pendiente"><span class="np-icono"></span><span>${p.texto}</span></li>`)
        .join('');
    return `
      <div class="np" aria-live="polite">
        <div class="np-barra" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="np-relleno"></div></div>
        <ul class="np-pasos">${pasos}</ul>
        <div class="np-dato">
          <div class="np-dato-tema">¿Sabías que…?</div>
          <p class="np-dato-texto"></p>
          <div class="np-dato-fuente"></div>
        </div>
      </div>`;
}

function contenedor() {
    return Swal.getHtmlContainer();
}

function pintarPaso(indice) {
    const raiz = contenedor();
    if (!raiz || !estado) return;
    raiz.querySelectorAll('.np-paso').forEach((li, i) => {
        li.dataset.estado = i < indice ? 'hecho' : i === indice ? 'activo' : 'pendiente';
        li.querySelector('.np-icono').textContent = i < indice ? '✓' : '';
    });
    const total = estado.proceso.pasos.length;
    pintarBarra((indice / total) * 100);
}

function pintarBarra(porcentaje) {
    const raiz = contenedor();
    if (!raiz) return;
    const valor = Math.max(0, Math.min(100, porcentaje));
    raiz.querySelector('.np-relleno').style.width = `${valor}%`;
    raiz.querySelector('.np-barra').setAttribute('aria-valuenow', String(Math.round(valor)));
}

function mostrarDato() {
    const raiz = contenedor();
    if (!raiz || !estado) return;
    const dato = DATOS[estado.dato % DATOS.length];
    estado.dato += 1;
    const texto = raiz.querySelector('.np-dato-texto');
    texto.classList.add('np-oculto');
    setTimeout(() => {
        raiz.querySelector('.np-dato-tema').textContent = `¿Sabías que…? · ${dato.tema}`;
        texto.textContent = dato.texto;
        raiz.querySelector('.np-dato-fuente').textContent = `Fuente: ${dato.fuente}`;
        texto.classList.remove('np-oculto');
    }, 200);
}

function avanzar() {
    if (!estado) return;
    const { proceso } = estado;
    const paso = proceso.pasos[estado.paso];

    // Paso que depende del servidor o de la IA: la barra avanza despacio sin llegar al final
    // del paso, hasta que llega el evento de terminado.
    if (paso.espera && !estado.terminado) {
        const total = proceso.pasos.length;
        const inicio = (estado.paso / total) * 100;
        const ancho = 100 / total;
        let fraccion = 0;
        estado.reloj = setInterval(() => {
            fraccion += (0.9 - fraccion) * 0.08;
            pintarBarra(inicio + ancho * fraccion);
        }, 400);
        return;
    }

    estado.reloj = setTimeout(() => {
        estado.paso += 1;
        if (estado.paso >= proceso.pasos.length) {
            if (estado.terminado) return exito();
            estado.paso = proceso.pasos.length - 1; // espera al servidor en el último paso
            return;
        }
        pintarPaso(estado.paso);
        avanzar();
    }, estado.terminado ? 250 : paso.ms);
}

function limpiar() {
    if (!estado) return;
    clearTimeout(estado.reloj);
    clearInterval(estado.reloj);
    clearInterval(estado.relojDatos);
}

function irA(url) {
    if (!url) return;
    if (window.Livewire?.navigate) window.Livewire.navigate(url);
    else window.location.assign(url);
}

function exito() {
    const { proceso, mensaje, url } = estado;
    limpiar();
    pintarPaso(proceso.pasos.length);
    estado = null;
    setTimeout(() => {
        Swal.fire({
            icon: 'success',
            title: mensaje || proceso.exito,
            text: 'Revísalo y ajústalo antes de aprobarlo: la decisión final es tuya.',
            confirmButtonText: 'Revisar',
            confirmButtonColor: '#059669',
            theme: 'auto',
        }).then(() => irA(url));
    }, 350);
}

/** Abre la alerta de progreso. tipo: 'plan' o 'menu'. */
export function iniciarProgreso(tipo = 'plan') {
    const proceso = PROCESOS[tipo] ?? PROCESOS.plan;
    limpiar();
    estilos();
    estado = {
        proceso,
        paso: 0,
        dato: Math.floor(Math.random() * DATOS.length),
        terminado: false,
        mensaje: null,
        url: null,
        inicio: Date.now(),
        reloj: null,
        relojDatos: null,
    };

    Swal.fire({
        title: proceso.titulo,
        html: html(proceso),
        showConfirmButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
        theme: 'auto',
        width: 520,
        didOpen: () => {
            pintarPaso(0);
            mostrarDato();
            estado.relojDatos = setInterval(mostrarDato, CAMBIO_DATO_MS);
            avanzar();
        },
    });
}

/** El servidor terminó: completa los pasos que falten y muestra el éxito. */
export function terminarProgreso(mensaje, url = null) {
    if (!estado) return;
    const actual = estado;
    const faltante = Math.max(0, DURACION_MINIMA_MS - (Date.now() - actual.inicio));
    setTimeout(() => {
        if (estado !== actual) return;
        estado.terminado = true;
        estado.mensaje = mensaje;
        estado.url = url;
        limpiar();
        estado.relojDatos = setInterval(mostrarDato, CAMBIO_DATO_MS);
        if (estado.paso >= estado.proceso.pasos.length - 1) {
            estado.paso = estado.proceso.pasos.length;
            return exito();
        }
        avanzar();
    }, faltante);
}

/** Algo falló: cierra el progreso y muestra el error. */
export function errorProgreso(mensaje) {
    limpiar();
    estado = null;
    Swal.fire({
        icon: 'error',
        title: 'No se pudo completar',
        text: mensaje || 'Intenta de nuevo en unos segundos.',
        confirmButtonText: 'Entendido',
        confirmButtonColor: '#059669',
        theme: 'auto',
    });
}

// Eventos del navegador ($dispatch de Alpine o window.dispatchEvent).
window.addEventListener('plan-progress:start', (e) => iniciarProgreso(e.detail?.tipo));

// Eventos que manda Livewire desde PHP con $this->dispatch(...).
document.addEventListener('livewire:init', () => {
    window.Livewire.on('plan-progress:done', (params) => terminarProgreso(params?.message, params?.url));
    window.Livewire.on('plan-progress:error', (params) => errorProgreso(params?.message));
});

window.NutriProgreso = { iniciar: iniciarProgreso, terminar: terminarProgreso, error: errorProgreso };
