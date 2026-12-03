import { Model } from 'vosk-browser';
import moduloAudio from './captura-voz.worklet.js?url&no-inline';

let modeloPreparado;

// En este comando de navegación, el modelo puede oír «deportes» por «reportes».
function ajustarComando(transcripcion) {
    return transcripcion.replace(/^(abre|abrir|busca|buscar|ve a|ir a)( los)? deportes$/i, '$1$2 reportes');
}

function cargarModelo(url) {
    modeloPreparado ??= new Promise((resolve, reject) => {
        const modelo = new Model(url, -1);
        const plazo = setTimeout(fallar, 120000);
        function limpiar() {
            clearTimeout(plazo);
            modelo.removeEventListener('error', fallar);
            modelo.removeEventListener('load', completar);
        }
        function fallar() {
            limpiar();
            modelo.terminate();
            reject(new Error('No se pudo cargar el reconocimiento local. Revisa la conexión con la aplicación y vuelve a intentarlo.'));
        }
        function completar({ detail }) {
            if (!detail.result) return fallar();
            limpiar();
            resolve(modelo);
        }
        modelo.addEventListener('error', fallar);
        modelo.addEventListener('load', completar);
    }).catch(error => {
        modeloPreparado = null;
        throw error;
    });
    return modeloPreparado;
}

export function transcribirMuestras(modelo, muestras, frecuencia) {
    if (!muestras.length) return Promise.resolve('');
    const reconocedor = new modelo.KaldiRecognizer(frecuencia);
    return new Promise((resolve, reject) => {
        const partes = [];
        let solicitandoFinal = false;
        const plazo = setTimeout(() => acabar(new Error('El reconocimiento tardó demasiado. Intenta con un comando más corto.')), 20000);
        function acabar(error) {
            clearTimeout(plazo);
            reconocedor.remove();
            if (error) reject(error);
            else resolve(ajustarComando(partes.join(' ')));
        }
        function solicitarFinal() {
            solicitandoFinal = true;
            reconocedor.retrieveFinalResult();
        }
        reconocedor.on('result', ({ result }) => {
            if (result.text?.trim()) partes.push(result.text.trim());
            if (solicitandoFinal) acabar();
            else solicitarFinal();
        });
        reconocedor.on('partialresult', () => {
            if (!solicitandoFinal) solicitarFinal();
        });
        reconocedor.on('error', () => acabar(new Error('No se pudo procesar la grabación.')));
        reconocedor.acceptWaveformFloat(muestras, frecuencia);
    });
}

export async function abrirCapturaLocal(contexto, url, signal, alTerminar) {
    const modelo = await cargarModelo(url);
    signal.throwIfAborted();
    await contexto.audioWorklet.addModule(moduloAudio);
    signal.throwIfAborted();
    const flujo = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1 } });
    let microfono;
    let capturador;
    const bloques = [];
    let completarVaciado;
    let muestrasConVoz = 0;
    let muestrasEnSilencio = 0;
    let terminando = false;
    function cerrar() {
        flujo.getTracks().forEach(pista => pista.stop());
        microfono?.disconnect();
        capturador?.disconnect();
        capturador?.port.close();
    }
    try {
        signal.throwIfAborted();
        microfono = contexto.createMediaStreamSource(flujo);
        capturador = new AudioWorkletNode(contexto, 'captura-voz', { channelCount: 1, channelCountMode: 'explicit' });
        capturador.port.onmessage = ({ data }) => {
            if (data === null) {
                completarVaciado?.();
                return;
            }
            bloques.push(data);
            if (terminando) return;
            const energia = data.reduce((total, muestra) => total + muestra * muestra, 0) / data.length;
            if (energia >= 0.012 ** 2) {
                muestrasConVoz += data.length;
                muestrasEnSilencio = 0;
            } else if (muestrasConVoz >= contexto.sampleRate * 0.16) {
                muestrasEnSilencio += data.length;
                if (muestrasEnSilencio >= contexto.sampleRate * 0.9) {
                    terminando = true;
                    alTerminar();
                }
            }
        };
        microfono.connect(capturador).connect(contexto.destination);
        return {
            cancelar: cerrar,
            async finalizar() {
                terminando = true;
                flujo.getTracks().forEach(pista => pista.stop());
                try {
                    await new Promise(resolve => {
                        const plazo = setTimeout(resolve, 500);
                        completarVaciado = () => { clearTimeout(plazo); resolve(); };
                        capturador.port.postMessage('vaciar');
                    });
                } finally {
                    cerrar();
                }
                const muestras = new Float32Array(bloques.reduce((total, bloque) => total + bloque.length, 0));
                let posicion = 0;
                for (const bloque of bloques) {
                    muestras.set(bloque, posicion);
                    posicion += bloque.length;
                }
                return transcribirMuestras(modelo, muestras, contexto.sampleRate);
            },
        };
    } catch (error) {
        cerrar();
        throw error;
    }
}
