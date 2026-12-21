/* Ubicación del evento en un mapa (MapLibre + OpenFreeMap).

   Archivo compartido: deboletoadmin (static/assets/js/ubicacion/), DeBoleto Organizer
   (static/js/ubicacion/) y DeBoletoCOM (resources/js/ubicacion/) usan una copia idéntica.
   Necesita MapLibre GL (window.maplibregl u opciones.maplibregl).

   UbicacionEditor.mount(elemento, {
       latitud, longitud,              // posición guardada; sin ella abre en Ciudad de México
       buscarUrl: "/…/buscar",         // GET ?q=&lat=&lng= -> {resultados: [ubicación…]}
       reversoUrl: "/…/reverso",       // GET ?lat=&lng=    -> {ubicacion: ubicación}
       campos: {lugar, direccion, localidad, municipio, estado, latitud, longitud},  // inputs
       alCambiar: function (ubicacion) {},   // opcional, después de llenar los campos
       estilo: "https://…/style.json",       // mapa base (por defecto OpenFreeMap liberty)
   })

   ubicación = {lugar, direccion, localidad, municipio, estado, latitud, longitud, etiqueta}

   Mover el marcador (arrastrar, clic en el mapa, buscar o "mi ubicación") llena los campos;
   siguen siendo editables a mano. El lugar solo se reemplaza si está vacío o lo puso el mapa. */
(function (global) {
    "use strict";

    var ESTILO = "https://tiles.openfreemap.org/styles/liberty";
    var CENTRO = { latitud: 19.4326, longitud: -99.1332 };
    var CAMPOS = ["direccion", "localidad", "municipio", "estado"];
    var ESPERA_BUSQUEDA = 350;

    var CSS = "" +
        ".ube{display:grid;gap:8px;font:14px/1.45 system-ui,-apple-system,'Segoe UI',sans-serif;color:#1f2937}" +
        ".ube *{box-sizing:border-box}" +
        ".ube-bar{display:flex;gap:6px;position:relative}" +
        ".ube-q{flex:1;min-width:0;padding:9px 11px;border:1px solid #cfd4da;border-radius:8px;font:inherit;background:#fff;color:inherit}" +
        ".ube-yo{flex:none;width:42px;border:1px solid #cfd4da;border-radius:8px;background:#fff;cursor:pointer;display:grid;place-items:center;color:#079b72}" +
        ".ube-yo:hover{background:#ecfdf5}" +
        ".ube-list{position:absolute;left:0;right:48px;top:calc(100% + 4px);z-index:20;margin:0;padding:4px;list-style:none;background:#fff;border:1px solid #d1d5db;border-radius:10px;box-shadow:0 10px 24px rgba(0,0,0,.14);max-height:280px;overflow-y:auto}" +
        ".ube-list[hidden]{display:none}" +
        ".ube-opt{padding:8px 10px;border-radius:7px;cursor:pointer}" +
        ".ube-opt b{display:block;font-weight:600}.ube-opt small{display:block;color:#6b7280}" +
        ".ube-opt.on,.ube-opt:hover{background:#ecfdf5}" +
        ".ube-vacio{padding:8px 10px;color:#6b7280}" +
        ".ube-map{position:relative;height:var(--ube-alto,300px);border:1px solid #dfe3ea;border-radius:10px;overflow:hidden;background:#eef1f4}" +
        ".ube-msg{margin:0;font-size:12.5px;color:#6b7280}" +
        ".ube-msg[data-tipo=ok]{color:#06855f}.ube-msg[data-tipo=error]{color:#b91c1c}" +
        ".ube :focus-visible{outline:2px solid #079b72;outline-offset:2px}";

    function estilos() {
        if (document.getElementById("ube-css")) return;
        var s = document.createElement("style");
        s.id = "ube-css";
        s.textContent = CSS;
        document.head.appendChild(s);
    }

    function numero(valor) {
        var n = parseFloat(valor);
        return isFinite(n) ? n : null;
    }

    function texto(valor) {
        return String(valor == null ? "" : valor).replace(/\s+/g, " ").trim();
    }

    function mount(elemento, opciones) {
        opciones = opciones || {};
        var maplibregl = opciones.maplibregl || global.maplibregl;
        var campos = opciones.campos || {};
        estilos();

        elemento.innerHTML = "" +
            '<div class="ube">' +
            '<div class="ube-bar">' +
            '<input type="search" class="ube-q" placeholder="Busca el lugar o la calle" autocomplete="off" ' +
            'role="combobox" aria-expanded="false" aria-autocomplete="list" aria-label="Buscar la ubicación del evento">' +
            '<button type="button" class="ube-yo" title="Usar mi ubicación" aria-label="Usar mi ubicación">' +
            '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' +
            '<circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg></button>' +
            '<ul class="ube-list" role="listbox" hidden></ul>' +
            "</div>" +
            '<div class="ube-map" aria-label="Mapa: arrastra el marcador hasta el lugar del evento"></div>' +
            '<p class="ube-msg" aria-live="polite">Busca el lugar, toca el mapa o arrastra el marcador para llenar la dirección.</p>' +
            "</div>";

        var raiz = elemento.firstChild;
        var buscador = raiz.querySelector(".ube-q");
        var lista = raiz.querySelector(".ube-list");
        var yo = raiz.querySelector(".ube-yo");
        var aviso = raiz.querySelector(".ube-msg");
        var lienzo = raiz.querySelector(".ube-map");

        function avisar(mensaje, tipo) {
            aviso.textContent = mensaje;
            aviso.setAttribute("data-tipo", tipo || "");
        }

        if (!maplibregl) {
            lienzo.hidden = true;
            avisar("No se pudo cargar el mapa. Escribe la dirección a mano.", "error");
            return { mover: function () {}, destruir: function () { elemento.innerHTML = ""; } };
        }

        var lat = numero(opciones.latitud);
        var lng = numero(opciones.longitud);
        var guardado = lat !== null && lng !== null;
        var inicio = guardado ? [lng, lat] : [CENTRO.longitud, CENTRO.latitud];

        var mapa = new maplibregl.Map({
            container: lienzo,
            style: opciones.estilo || ESTILO,
            center: inicio,
            zoom: guardado ? 16 : 11,
            cooperativeGestures: true,
            attributionControl: { compact: true }
        });
        mapa.addControl(new maplibregl.NavigationControl({ showCompass: false }), "top-right");
        var marcador = new maplibregl.Marker({ color: "#079b72", draggable: true }).setLngLat(inicio).addTo(mapa);

        var ultimoLugarAuto = "";
        var peticion = 0;

        function escribir(nombre, valor) {
            var input = campos[nombre];
            if (!input) return;
            input.value = valor == null ? "" : valor;
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
        }

        function escribirLugar(valor) {
            var input = campos.lugar;
            if (!input) return false;
            var actual = texto(input.value);
            if (actual && actual !== ultimoLugarAuto) return false;
            ultimoLugarAuto = valor || "";
            escribir("lugar", valor || "");
            return !!valor;
        }

        function coordenadas(latitud, longitud) {
            escribir("latitud", latitud.toFixed(6));
            escribir("longitud", longitud.toFixed(6));
        }

        function aplicar(ubicacion) {
            var llenos = [];
            if (escribirLugar(texto(ubicacion.lugar))) llenos.push("lugar");
            CAMPOS.forEach(function (nombre) {
                if (!campos[nombre]) return;
                var valor = texto(ubicacion[nombre]);
                escribir(nombre, valor);
                if (valor) llenos.push(nombre === "direccion" ? "dirección" : nombre);
            });
            if (llenos.length) {
                avisar("Listo: se llenó " + llenos.join(", ") + ". Revisa que sea correcto.", "ok");
            } else {
                avisar("No encontramos una dirección en ese punto. Escríbela a mano.", "error");
            }
            if (typeof opciones.alCambiar === "function") opciones.alCambiar(ubicacion);
        }

        function moverA(latitud, longitud, zoom) {
            marcador.setLngLat([longitud, latitud]);
            mapa.easeTo({ center: [longitud, latitud], zoom: zoom || Math.max(mapa.getZoom(), 15) });
        }

        function pedir(url, parametros) {
            var u = new URL(url, global.location.href);
            Object.keys(parametros).forEach(function (k) { u.searchParams.set(k, parametros[k]); });
            return fetch(u.toString(), { headers: { Accept: "application/json" }, credentials: "same-origin" })
                .then(function (r) {
                    if (!r.ok) throw new Error("HTTP " + r.status);
                    return r.json();
                });
        }

        function reverso(latitud, longitud) {
            coordenadas(latitud, longitud);
            if (!opciones.reversoUrl) return;
            var id = ++peticion;
            avisar("Buscando la dirección…");
            pedir(opciones.reversoUrl, { lat: latitud.toFixed(6), lng: longitud.toFixed(6) })
                .then(function (datos) {
                    if (id !== peticion) return;
                    if (!datos || !datos.ubicacion) throw new Error("sin resultados");
                    aplicar(Object.assign({}, datos.ubicacion, { latitud: latitud, longitud: longitud }));
                })
                .catch(function () {
                    if (id === peticion) avisar("No pudimos obtener la dirección. Escríbela a mano.", "error");
                });
        }

        marcador.on("dragend", function () {
            var p = marcador.getLngLat();
            reverso(p.lat, p.lng);
        });

        mapa.on("click", function (e) {
            moverA(e.lngLat.lat, e.lngLat.lng, mapa.getZoom());
            reverso(e.lngLat.lat, e.lngLat.lng);
        });

        /* ---- Búsqueda ---- */
        var resultados = [];
        var activo = -1;
        var temporizador = null;
        var busqueda = 0;

        function cerrarLista() {
            lista.hidden = true;
            buscador.setAttribute("aria-expanded", "false");
            activo = -1;
        }

        function pintarLista() {
            lista.innerHTML = "";
            if (!resultados.length) {
                var vacio = document.createElement("li");
                vacio.className = "ube-vacio";
                vacio.textContent = "Sin resultados. Prueba con otra búsqueda o toca el mapa.";
                lista.appendChild(vacio);
            }
            resultados.forEach(function (r, i) {
                var li = document.createElement("li");
                li.className = "ube-opt" + (i === activo ? " on" : "");
                li.setAttribute("role", "option");
                var titulo = document.createElement("b");
                titulo.textContent = r.lugar || r.direccion || r.localidad || r.etiqueta;
                var detalle = document.createElement("small");
                detalle.textContent = r.etiqueta;
                li.appendChild(titulo);
                li.appendChild(detalle);
                li.addEventListener("mousedown", function (e) {
                    e.preventDefault();
                    elegir(i);
                });
                lista.appendChild(li);
            });
            lista.hidden = false;
            buscador.setAttribute("aria-expanded", "true");
        }

        function elegir(i) {
            var r = resultados[i];
            if (!r) return;
            cerrarLista();
            buscador.value = r.lugar || r.etiqueta || "";
            var latitud = numero(r.latitud);
            var longitud = numero(r.longitud);
            if (latitud === null || longitud === null) return;
            peticion++;
            moverA(latitud, longitud, 17);
            coordenadas(latitud, longitud);
            aplicar(r);
        }

        function buscar() {
            var q = texto(buscador.value);
            if (q.length < 3 || !opciones.buscarUrl) {
                cerrarLista();
                return;
            }
            var id = ++busqueda;
            var centro = mapa.getCenter();
            pedir(opciones.buscarUrl, { q: q, lat: centro.lat.toFixed(4), lng: centro.lng.toFixed(4) })
                .then(function (datos) {
                    if (id !== busqueda) return;
                    resultados = (datos && datos.resultados) || [];
                    activo = resultados.length ? 0 : -1;
                    pintarLista();
                })
                .catch(function () {
                    if (id === busqueda) avisar("La búsqueda no está disponible. Toca el mapa o escribe la dirección.", "error");
                });
        }

        buscador.addEventListener("input", function () {
            clearTimeout(temporizador);
            temporizador = setTimeout(buscar, ESPERA_BUSQUEDA);
        });
        buscador.addEventListener("keydown", function (e) {
            if (e.key === "Enter") {
                e.preventDefault();
                if (!lista.hidden && activo >= 0) elegir(activo);
                else { clearTimeout(temporizador); buscar(); }
                return;
            }
            if (lista.hidden) return;
            if (e.key === "ArrowDown" || e.key === "ArrowUp") {
                e.preventDefault();
                var paso = e.key === "ArrowDown" ? 1 : -1;
                activo = (activo + paso + resultados.length) % Math.max(resultados.length, 1);
                pintarLista();
            } else if (e.key === "Escape") {
                cerrarLista();
            }
        });
        buscador.addEventListener("blur", function () { setTimeout(cerrarLista, 150); });

        /* ---- Mi ubicación ---- */
        if (!("geolocation" in navigator)) {
            yo.hidden = true;
        } else {
            yo.addEventListener("click", function () {
                avisar("Obteniendo tu ubicación…");
                navigator.geolocation.getCurrentPosition(function (pos) {
                    moverA(pos.coords.latitude, pos.coords.longitude, 17);
                    reverso(pos.coords.latitude, pos.coords.longitude);
                }, function () {
                    avisar("No pudimos acceder a tu ubicación. Busca el lugar o mueve el marcador.", "error");
                }, { enableHighAccuracy: true, timeout: 10000 });
            });
        }

        return {
            mapa: mapa,
            mover: function (latitud, longitud) {
                var la = numero(latitud);
                var lo = numero(longitud);
                if (la === null || lo === null) return;
                moverA(la, lo, 16);
            },
            redimensionar: function () { mapa.resize(); },
            destruir: function () {
                mapa.remove();
                elemento.innerHTML = "";
            }
        };
    }

    var api = { mount: mount };
    if (typeof module === "object" && module.exports) module.exports = api;
    global.UbicacionEditor = api;
})(typeof window !== "undefined" ? window : this);
