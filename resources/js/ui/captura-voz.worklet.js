class CapturaVoz extends AudioWorkletProcessor {
    bloque = new Float32Array(2048);
    usados = 0;

    constructor() {
        super();
        this.port.onmessage = () => {
            this.enviarBloque();
            this.port.postMessage(null);
        };
    }

    enviarBloque() {
        if (!this.usados) return;
        const muestras = this.bloque.slice(0, this.usados);
        this.port.postMessage(muestras, [muestras.buffer]);
        this.usados = 0;
    }

    process(entradas) {
        for (const muestra of entradas[0]?.[0] ?? []) {
            this.bloque[this.usados++] = muestra;
            if (this.usados === this.bloque.length) this.enviarBloque();
        }
        return true;
    }
}

registerProcessor('captura-voz', CapturaVoz);
