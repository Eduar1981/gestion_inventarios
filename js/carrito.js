document.addEventListener("DOMContentLoaded", function () {
    // ─────────────────────────────────────────────────────────────
    // 0) Limpieza inicial del carrito si aplica
    // ─────────────────────────────────────────────────────────────
    if (sessionStorage.getItem("limpiarCarrito") === "true") {
        localStorage.removeItem("carrito");
        sessionStorage.removeItem("limpiarCarrito");
    }

    // ─────────────────────────────────────────────────────────────
    // 1) Estado y utilidades
    // ─────────────────────────────────────────────────────────────
    let carrito = JSON.parse(localStorage.getItem("carrito")) || [];

    // Estado de crédito
    let plazoCreditoSeleccionado = null;
    let observacionesCredito = "";

    // Estado del cliente (incluye campos para Factus)
    let documentoCliente = null;
    let nombreCliente = null;
    let apellidoCliente = null;
    let correoCliente = null;

    let tipoPersonaCliente = null;
    let tipoDocumentoCliente = null;
    let municipioCliente = null;
    let tributoCliente = "21"; // por defecto
    let direccionCliente = null;
    let telefonoCliente = null;
    let fechaNacimientoCliente = null;      // 🔧 declarado para evitar ReferenceError
    let nombreComercialCliente = null;      // 🔧 declarado para evitar ReferenceError

    // Helpers de formato
    const formatNumber = (value) => {
        let number = parseInt(String(value).replace(/[^0-9]/g, ""), 10);
        if (isNaN(number)) number = 0;
        return "$" + number.toLocaleString("es-CO");
    };
    const unformatNumber = (value) => {
        if (!value) return "0";
        return String(value).replace(/\$/g, "").replace(/\./g, "").replace(/,/g, "");
    };
    const parseNumber = (v) => {
        if (typeof v === "number") return v;
        const s = (v || "").toString().replace(/[^0-9.,]/g, "").replace(/\./g, "").replace(",", ".");
        return s ? parseFloat(s) : 0;
    };
    // Obtiene total a pagar PRIORIZANDO descuento si está visible
    const getTotalConDescuento = () => {
        const resumen = document.getElementById("resumenDescuento");
        const elDesc  = document.getElementById("totalConDescuento");
        if (resumen && resumen.style.display !== "none" && elDesc && elDesc.textContent) {
            return parseNumber(elDesc.textContent);
        }
        const elTotal = document.getElementById("totalVenta");
        return elTotal ? parseNumber(elTotal.textContent) : 0;
    };

    // Debounce simple
    const debounce = (fn, ms=300) => {
        let t;
        return (...args) => {
            clearTimeout(t);
            t = setTimeout(() => fn.apply(null, args), ms);
        };
    };

    // ─────────────────────────────────────────────────────────────
    // 2) Referencias DOM (usa guards para evitar errores)
    // ─────────────────────────────────────────────────────────────
    const $ = (id) => document.getElementById(id);

    const buscarProducto        = $("buscarProducto");
    const sugerencias           = $("sugerencias");
    const nombreProducto        = $("nombreProducto");
    const disponibleProducto    = $("disponibleProducto");
    const precioProducto        = $("precioProducto");
    const cantidadProducto      = $("cantidadProducto");

    const metodoPago            = $("metodo_pago");
    const campoRecibido         = $("campoRecibido");
    const inputRecibido         = $("recibido");
    const campoCambio           = $("campoCambio");
    const cambioSpan            = $("cambio");

    const resumenTabla          = $("resumenTabla");
    const totalVentaResumen     = $("totalVenta");
    const totalItems            = $("total_items");

    const campoDescuento        = $("campoDescuento");
    const inputDescuento        = $("descuento");
    const resumenDescuento      = $("resumenDescuento");
    const subtotalAntesDescuento= $("subtotalAntesDescuento");
    const valorDescuento        = $("valorDescuento");
    const totalConDescuentoEl   = $("totalConDescuento");

    // Modal selección cliente
    const modalSeleccionCliente = $("modalSeleccionCliente");
    const buscarClienteInput    = $("buscarClienteInput");
    const sugerenciasCliente    = $("sugerenciasCliente");
    const botonRegistrarCliente = $("botonRegistrarCliente");
    const abrirRegistroCliente  = $("abrirRegistroCliente");
    const formNuevoCliente      = $("formNuevoCliente");
    const cerrarModalSeleccion  = $("cerrarModalSeleccion");
    const btnClienteGenerico    = $("btnClienteGenerico");
    const tablaDatosCliente     = $("tablaDatosCliente");
    const datosClienteEncontrado= $("datosClienteEncontrado");

    // Modal crédito
    const modalCreditoCliente   = $("modalCreditoCliente");
    const plazoCredito          = $("plazoCredito");
    const observacionesCreditoEl= $("observacionesCredito");
    const confirmarCreditoVenta = $("confirmarCreditoVenta");
    const cerrarModalCredito    = $("cerrarModalCredito");

    // Botones principales
    const agregarProductoBtn    = $("agregarProducto");
    const finalizarCompraBtn    = $("finalizarCompra");

    // Documento operador
    const documentoOperadorInput= $("documentoOperador");

    // ─────────────────────────────────────────────────────────────
    // 3) Búsqueda y selección de PRODUCTOS
    // ─────────────────────────────────────────────────────────────
    const seleccionarProducto = (producto) => {
        if (!producto) return;
        if (buscarProducto)      buscarProducto.value = producto.nombre || "";
        if (nombreProducto) {
            nombreProducto.textContent = producto.nombre || "";
            nombreProducto.dataset.id  = producto.cont_producto || "";
        }
        if (disponibleProducto)  disponibleProducto.textContent = producto.cantidad ?? "";
        if (precioProducto)      precioProducto.textContent = formatNumber((producto.precio_venta || 0).toString());
        if (sugerencias) {
            sugerencias.innerHTML = "";
            sugerencias.style.display = "none";
        }
    };

    const pintarSugerenciasProducto = (data=[]) => {
        if (!sugerencias) return;
        sugerencias.innerHTML = "";
        if (!data.length) {
            sugerencias.style.display = "none";
            return;
        }
        sugerencias.style.display = "block";
        data.forEach(prod => {
            const item = document.createElement("div");
            item.classList.add("sugerencia");
            item.textContent = prod.nombre;
            Object.assign(item.style, {padding:"10px",border:"1px solid black",background:"white",cursor:"pointer"});
            const handleSelection = (e) => { e.preventDefault(); seleccionarProducto(prod); sugerencias.style.display="none"; };
            item.addEventListener("click", handleSelection);
            item.addEventListener("touchstart", handleSelection);
            sugerencias.appendChild(item);
        });
    };

    const buscarProductos = async (query) => {
        const res = await fetch(`buscar_productos.php?query=${encodeURIComponent(query)}`, {
            method: "GET",
            credentials: "include",
            headers: { "Accept": "application/json", "Cache-Control": "no-cache" }
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
    };

    if (buscarProducto) {
        buscarProducto.addEventListener("input", debounce(async () => {
            const q = buscarProducto.value.trim();
            if (q.length < 3) {
                if (sugerencias) { sugerencias.innerHTML = ""; sugerencias.style.display = "none"; }
                return;
            }
            try {
                const data = await buscarProductos(q);
                pintarSugerenciasProducto(data || []);
            } catch (e) {
                console.error("Error en fetch productos:", e);
                if (sugerencias) {
                    sugerencias.innerHTML = "<div class='error'>Error al cargar productos. Intente nuevamente.</div>";
                    sugerencias.style.display = "block";
                }
            }
        }, 300));
    }

    // ─────────────────────────────────────────────────────────────
    // 4) Carrito: pintar, totalizar, modificar y eliminar
    // ─────────────────────────────────────────────────────────────
    const actualizarCarrito = () => {
        if (!resumenTabla) return;

        resumenTabla.innerHTML = `
            <tr>
                <th>Producto</th>
                <th>Subtotal</th>
                <th>Cantidad</th>
            </tr>`;

        let total = 0;
        let items = 0;

        carrito.forEach((producto, index) => {
            const subtotal = (producto.cantidad || 0) * (producto.precio || 0);
            total += subtotal;
            items += producto.cantidad || 0;

            const row = resumenTabla.insertRow();
            row.innerHTML = `
                <td>${producto.nombre}</td>
                <td>${formatNumber(subtotal.toString())}</td>
                <td id="acciones">
                    <button onclick="window.modificarCantidad(${index}, -1)">-</button>
                    <span>${producto.cantidad}</span>
                    <button onclick="window.modificarCantidad(${index}, 1)">+</button>
                    <button id="elim_cantidad" onclick="window.eliminarProducto(${index})"><i class="lni lni-trash-can"></i></button>
                </td>`;
        });

        if (totalVentaResumen) totalVentaResumen.textContent = formatNumber(total.toString());
        if (totalItems)        totalItems.textContent = items;
        localStorage.setItem("carrito", JSON.stringify(carrito));

        // Si hay descuento visible, recalcula
        if (campoDescuento && campoDescuento.style.display === "block") {
            actualizarDescuento();
        }
        // Pago parcial (si existe) debe recalcular el resto
        actualizarRestoYRefs();
    };

    window.eliminarProducto = function (index) {
        carrito.splice(index, 1);
        actualizarCarrito();
    };
    window.modificarCantidad = function (index, cambio) {
        carrito[index].cantidad += cambio;
        if (carrito[index].cantidad <= 0) {
            window.eliminarProducto(index);
        } else {
            actualizarCarrito();
        }
    };

    // ─────────────────────────────────────────────────────────────
    // 5) Descuento y efectivo (recibido / cambio)
    // ─────────────────────────────────────────────────────────────
    const actualizarDescuento = () => {
        const totalOriginal = parseInt(unformatNumber(totalVentaResumen?.textContent || "0")) || 0;
        const descuento     = parseInt(inputDescuento?.value || "0") || 0;

        if (inputDescuento && descuento < 0) {
            alert("⚠️ El descuento no puede ser negativo.");
            inputDescuento.value = 0;
        }
        const descOk = Math.min(descuento, totalOriginal);
        const nuevoTotal = totalOriginal - descOk;

        if (subtotalAntesDescuento) subtotalAntesDescuento.textContent = formatNumber(totalOriginal.toString());
        if (valorDescuento)         valorDescuento.textContent         = formatNumber(descOk.toString());
        if (totalConDescuentoEl)    totalConDescuentoEl.textContent    = formatNumber(nuevoTotal.toString());

        // Si hay recibido, recalcula cambio
        if (inputRecibido && inputRecibido.value) {
            const recibido = parseInt(inputRecibido.value.replace(/\D/g, "")) || 0;
            const cambio = recibido - nuevoTotal;
            if (cambioSpan) cambioSpan.textContent = "$" + Math.max(cambio, 0).toLocaleString("es-CO");
            if (campoCambio) campoCambio.style.display = "block";
        }
        actualizarRestoYRefs();
    };

    if (inputDescuento) {
        inputDescuento.addEventListener("input", actualizarDescuento);
    }

    // Manejo efectivo (recibido/cambio)
    let timeoutRecibido = null;
    if (inputRecibido) {
        inputRecibido.addEventListener("input", function (e) {
            let valorNumerico = e.target.value.replace(/\D/g, "");
            if (valorNumerico === "") {
                e.target.value = "";
                if (cambioSpan) cambioSpan.textContent = "$0";
                if (campoCambio) campoCambio.style.display = "block";
                return;
            }
            if (valorNumerico.length > 9) valorNumerico = valorNumerico.substring(0, 9);

            e.target.value = parseInt(valorNumerico).toLocaleString("es-CO");

            clearTimeout(timeoutRecibido);
            timeoutRecibido = setTimeout(() => {
                const recibido = parseInt(valorNumerico) || 0;
                const totalPagar = getTotalConDescuento();
                const cambio = recibido - totalPagar;

                if (cambioSpan) cambioSpan.textContent = "$" + Math.max(cambio, 0).toLocaleString("es-CO");
                if (campoCambio) campoCambio.style.display = "block";
            }, 250);
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 6) Pago parcial (UI dinámica + cálculo de resto y refs)
    // ─────────────────────────────────────────────────────────────
    const medioPago = $("medio_pago");
    let chkParcial, montoParcial, metodo1Sel, metodo2Sel, refParcial, refResto, refParcialWrap, refRestoWrap, parcialFields, restoSpan;

    const crearUIPagoParcial = () => {
        if (!medioPago) return;

        const parcialBox = document.createElement("div");
        parcialBox.id = "pago_parcial_box";
        parcialBox.style.marginTop = "10px";
        parcialBox.innerHTML = `
          <label style="display:block;margin:8px 0;">
            <input type="checkbox" id="togglePagoParcial"> ¿Pago parcial?
          </label>

          <div id="parcialFields" style="display:none; padding:8px; border:1px solid #eee; border-radius:8px;">
            <div style="margin-bottom:6px;">
              <label>Monto parcial:</label>
              <input type="text" id="monto_parcial" placeholder="0" inputmode="numeric" style="margin-left:6px; width:140px;">
              <span style="margin-left:6px;">(Se aplica contra el total con descuento)</span>
            </div>

            <div style="display:flex; gap:10px; align-items:center; margin-top:8px;">
              <div>
                <label for="metodo_pago2">Método restante:</label>
                <select id="metodo_pago2" style="margin-left:6px;">
                  <option value="">Elige...</option>
                  <option value="efectivo">EFECTIVO</option>
                  <option value="nequi">NEQUI</option>
                  <option value="transferencia">TRANSFERENCIA</option>
                </select>
              </div>

              <div id="ref_parcial_wrap" style="display:none;">
                <label for="ref_parcial">Ref. parcial:</label>
                <input type="text" id="ref_parcial" placeholder="Obligatoria si NEQUI/TRANSFERENCIA">
              </div>
            </div>

            <div style="display:flex; align-items:center; gap:8px; margin-top:8px;">
              <span>Método inicial (select principal):</span>
              <select id="metodo_pago_principal" disabled>
                <option value="efectivo">EFECTIVO</option>
                <option value="nequi">NEQUI</option>
                <option value="transferencia">TRANSFERENCIA</option>
              </select>
              <span style="margin-left:10px;">Resto calculado: <strong><span id="restoCalculado">0</span></strong></span>
            </div>

            <div id="ref_resto_wrap" style="display:none; margin-top:8px;">
              <label for="ref_resto">Ref. resto:</label>
              <input type="text" id="ref_resto" placeholder="Obligatoria si NEQUI/TRANSFERENCIA">
            </div>
          </div>
        `;

        // Insertar debajo del select original
        medioPago.insertAdjacentElement("afterend", parcialBox);

        // Wire elementos
        chkParcial        = $("togglePagoParcial");
        montoParcial      = $("monto_parcial");
        metodo1Sel        = $("metodo_pago"); // select original
        metodo2Sel        = $("metodo_pago2");
        refParcial        = $("ref_parcial");
        refResto          = $("ref_resto");
        refParcialWrap    = $("ref_parcial_wrap");
        refRestoWrap      = $("ref_resto_wrap");
        parcialFields     = $("parcialFields");
        restoSpan         = $("restoCalculado");

        // Sincroniza el select deshabilitado con el principal
        const metodoPagoPrincipal = $("metodo_pago_principal");
        if (metodoPagoPrincipal && metodo1Sel) metodoPagoPrincipal.value = metodo1Sel.value || "";

        // 🔧 NUEVO: reconstruir opciones del método restante excluyendo el principal
        const rellenarMetodo2Options = () => {
            if (!metodo2Sel || !metodo1Sel) return;
            const principal = metodo1Sel.value || "";
            const opciones = [
                {v:"efectivo", t:"EFECTIVO"},
                {v:"nequi", t:"NEQUI"},
                {v:"transferencia", t:"TRANSFERENCIA"}
            ];
            const prev = metodo2Sel.value;
            metodo2Sel.innerHTML = `<option value="">Elige...</option>`;
            opciones
              .filter(o => o.v !== principal)
              .forEach(o => {
                const opt = document.createElement("option");
                opt.value = o.v; opt.textContent = o.t;
                metodo2Sel.appendChild(opt);
              });
            // Si el valor previo coincide con el nuevo set, mantenlo
            if ([...metodo2Sel.options].some(o => o.value === prev)) metodo2Sel.value = prev;
        };

        const onChangePrincipal = () => {
            if (metodoPagoPrincipal && metodo1Sel) metodoPagoPrincipal.value = metodo1Sel.value || "";
            rellenarMetodo2Options(); // 🔧
            actualizarRestoYRefs();
        };
        if (metodo1Sel) metodo1Sel.addEventListener("change", onChangePrincipal);

        if (chkParcial) {
            chkParcial.addEventListener("change", () => {
                if (!parcialFields) return;
                parcialFields.style.display = chkParcial.checked ? "block" : "none";
                // 🔧 si se activa pago parcial, ocultar recibido/cambio globales
                if (chkParcial.checked) {
                    if (campoRecibido) campoRecibido.style.display = "none";
                    if (campoCambio)   campoCambio.style.display   = "none";
                    if (inputRecibido) inputRecibido.value        = "";
                }
                actualizarRestoYRefs();
            });
        }
        [montoParcial, metodo2Sel].forEach(el => {
            if (!el) return;
            el.addEventListener("input", actualizarRestoYRefs);
            el.addEventListener("change", actualizarRestoYRefs);
        });

        // 🔧 NUEVO: formateo COP del monto parcial + recálculo
        if (montoParcial) {
            let to;
            const formatMontoParcial = () => {
                const raw = (montoParcial.value || "").replace(/\D/g, "");
                montoParcial.value = raw ? parseInt(raw,10).toLocaleString("es-CO") : "";
                actualizarRestoYRefs();
            };
            montoParcial.addEventListener("input", () => {
                clearTimeout(to);
                to = setTimeout(formatMontoParcial, 200);
            });
        }

        // init opciones método restante
        rellenarMetodo2Options();
    };

    const actualizarRestoYRefs = () => {
        if (!chkParcial || !chkParcial.checked) return;
        const total     = getTotalConDescuento();
        const m1Raw     = (montoParcial?.value || "").replace(/\D/g, "");
        const m1        = parseInt(m1Raw || "0", 10);
        const resto     = Math.max(0, total - Math.max(0, m1));
        if (restoSpan)  restoSpan.textContent = resto.toLocaleString("es-CO");

        const m1Metodo  = metodoPago?.value || "";
        const m2Metodo  = metodo2Sel?.value || "";

        if (refParcialWrap) refParcialWrap.style.display = (m1Metodo === "nequi" || m1Metodo === "transferencia") ? "inline-flex" : "none";
        if (refRestoWrap)   refRestoWrap.style.display   = (m2Metodo === "nequi" || m2Metodo === "transferencia") ? "block"      : "none";
    };

    crearUIPagoParcial();

    // ─────────────────────────────────────────────────────────────
    // 7) Método de pago: mostrar campos dinámicos y reglas
    // ─────────────────────────────────────────────────────────────
    if (metodoPago) {
        metodoPago.addEventListener("change", function () {
            const metodo = metodoPago.value;

            if (metodo === "efectivo") {
                // si hay pago parcial activo, ocultamos recibido/cambio globales
                if (document.getElementById("togglePagoParcial")?.checked) {
                    if (campoRecibido) campoRecibido.style.display = "none";
                    if (campoCambio)   campoCambio.style.display   = "none";
                    if (inputRecibido) inputRecibido.value        = "";
                } else {
                    if (campoRecibido)      campoRecibido.style.display = "block";
                    if (campoDescuento)     campoDescuento.style.display = "block";
                    if (resumenDescuento)   resumenDescuento.style.display = "block";
                    if (inputRecibido)      inputRecibido.value = "";
                    if (campoCambio)        campoCambio.style.display = "none";
                    actualizarDescuento();
                }
            } else {
                if (campoRecibido)      campoRecibido.style.display = "none";
                if (campoDescuento)     campoDescuento.style.display = "block";
                if (resumenDescuento)   resumenDescuento.style.display = "block";
                if (campoCambio)        campoCambio.style.display = "none";
                if (inputRecibido)      inputRecibido.value = "";
                actualizarDescuento();
            }

            // Venta a crédito → abre modal + valida consumidor final
            if (metodo === "credito") {
                if (documentoCliente === "22222222222") {
                    alert("❌ No se permite venta a crédito con Consumidor Final. Selecciona un cliente real.");
                    metodoPago.value = "";
                    return;
                }
                if (modalCreditoCliente) modalCreditoCliente.style.display = "block";
            }
            actualizarRestoYRefs();
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 8) Búsqueda / selección de CLIENTE + registrar nuevo
    // ─────────────────────────────────────────────────────────────
    let timeoutBuscarCliente = null;

    const seleccionarClienteCredito = (cliente) => {
        documentoCliente = cliente.documento;
        if (tablaDatosCliente) {
            tablaDatosCliente.innerHTML = "";
            for (const campo in cliente) {
                const fila = document.createElement("tr");
                fila.innerHTML = `<td><strong>${campo}</strong></td><td>${cliente[campo]}</td>`;
                tablaDatosCliente.appendChild(fila);
            }
        }
        if (datosClienteEncontrado) datosClienteEncontrado.style.display = "block";
        if (botonRegistrarCliente)  botonRegistrarCliente.style.display  = "none";
    };

    if (buscarClienteInput) {
        buscarClienteInput.addEventListener("input", function () {
            const query = buscarClienteInput.value.trim();
            if (query.length < 3) {
                if (sugerenciasCliente) { sugerenciasCliente.innerHTML = ""; sugerenciasCliente.style.display = "none"; }
                return;
            }
            clearTimeout(timeoutBuscarCliente);
            timeoutBuscarCliente = setTimeout(() => {
                fetch(`buscar_cliente.php?query=${encodeURIComponent(query)}`)
                    .then(res => res.json())
                    .then(data => {
                        if (!sugerenciasCliente) return;
                        sugerenciasCliente.innerHTML = "";
                        sugerenciasCliente.style.display = "block";

                        if (!data || data.error || data.length === 0) {
                            sugerenciasCliente.innerHTML = "<div style='padding:10px;'>❌ Cliente no encontrado.</div>";
                            if (botonRegistrarCliente) botonRegistrarCliente.style.display = "block";
                            return;
                        }
                        if (botonRegistrarCliente) botonRegistrarCliente.style.display = "none";

                        data.forEach(cliente => {
                            const div = document.createElement("div");
                            div.textContent = `${cliente.documento} - ${cliente.nombre} ${cliente.apellido}`;
                            div.classList.add("sugerencia");
                            Object.assign(div.style, {padding:"10px",cursor:"pointer",borderBottom:"1px solid #ccc",background:"white"});

                            const seleccionar = () => {
                                documentoCliente     = cliente.documento;
                                nombreCliente        = cliente.nombre;
                                apellidoCliente      = cliente.apellido;
                                correoCliente        = cliente.correo;
                                tipoPersonaCliente   = cliente.tipo_persona;
                                tipoDocumentoCliente = cliente.tipo_documento;
                                municipioCliente     = cliente.municipio_id || cliente.ciudad;
                                tributoCliente       = cliente.tributo_id || "21";
                                direccionCliente     = cliente.direccion;
                                telefonoCliente      = cliente.celular;
                                fechaNacimientoCliente = cliente.fecha_nacimiento || null;
                                nombreComercialCliente = cliente.nom_comercial || null;

                                alert(`✅ Cliente seleccionado: ${cliente.nombre} ${cliente.apellido}`);
                                if (modalSeleccionCliente) modalSeleccionCliente.style.display = "none";
                                buscarClienteInput.value = "";
                                sugerenciasCliente.innerHTML = "";
                                sugerenciasCliente.style.display = "none";
                                seleccionarClienteCredito(cliente);
                            };

                            div.addEventListener("click", seleccionar);
                            div.addEventListener("touchstart", seleccionar);
                            sugerenciasCliente.appendChild(div);
                        });
                    })
                    .catch(err => {
                        console.error("Error al buscar cliente:", err);
                        if (!sugerenciasCliente) return;
                        sugerenciasCliente.innerHTML = "<div style='padding:10px;'>❌ Error al buscar cliente.</div>";
                        sugerenciasCliente.style.display = "block";
                    });
            }, 300);
        });
    }

    if (abrirRegistroCliente && formNuevoCliente) {
        abrirRegistroCliente.addEventListener("click", () => {
            formNuevoCliente.style.display = "block";
        });
    }

    const registrarNuevoClienteBtn = $("registrarNuevoCliente");
    if (registrarNuevoClienteBtn) {
        registrarNuevoClienteBtn.addEventListener("click", async function () {
            const doc           = ($("nuevoDocumento")?.value || "").trim();
            const nombre        = ($("nuevoNombre")?.value || "").trim();
            const apellido      = ($("nuevoApellido")?.value || "").trim();
            const correo        = ($("nuevoCorreo")?.value || "").trim();
            const direccion     = ($("nuevaDireccion")?.value || "").trim();
            const telefono      = ($("nuevoTelefono")?.value || "").trim();
            const tipoPersona   = ($("nuevoTipoPersona")?.value || "");
            const tipoDocumento = ($("nuevoTipoDocumento")?.value || "");
            const municipio     = ($("nuevoMunicipio")?.value || "");
            const tributo       = ($("nuevoTributo")?.value || "");
            const fechaNac      = ($("nuevaFechaNacimiento")?.value || "");
            const nomComercial  = ($("nuevoNombreComercial")?.value || "").trim();

            if (!doc || !nombre || !apellido || !correo || !direccion || !telefono ||
                !tipoPersona || !tipoDocumento || !municipio || !tributo || !fechaNac || !nomComercial) {
                alert("⚠ Todos los campos son obligatorios.");
                return;
            }

            const fd = new FormData();
            fd.append("ajax", "1");
            fd.append("tipo_persona",     tipoPersona);
            fd.append("tipo_documento",   tipoDocumento);
            fd.append("documento",        doc);
            fd.append("nombre",           nombre);
            fd.append("apellido",         apellido);
            fd.append("fecha_nacimiento", fechaNac);
            fd.append("celular",          telefono);
            fd.append("correo",           correo);
            fd.append("ciudad",           municipio);
            fd.append("direccion",        direccion);
            fd.append("nom_comercial",    nomComercial);
            fd.append("tributo_id",       tributo);

            try {
                const res  = await fetch("registrar_clientes.php", {
                    method: "POST",
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    body: fd
                });
                const json = await res.json();
                if (!res.ok || !json.ok) throw new Error(json.error || res.statusText);

                // Setea variables globales
                documentoCliente       = doc;
                nombreCliente          = nombre;
                apellidoCliente        = apellido;
                correoCliente          = correo;
                direccionCliente       = direccion;
                telefonoCliente        = telefono;
                tipoPersonaCliente     = tipoPersona;
                tipoDocumentoCliente   = tipoDocumento;
                municipioCliente       = municipio;
                tributoCliente         = tributo;
                fechaNacimientoCliente = fechaNac;
                nombreComercialCliente = nomComercial;

                alert("✅ Cliente registrado con éxito. Ahora puedes agregar productos.");
                if (formNuevoCliente)       formNuevoCliente.style.display = "none";
                if (modalSeleccionCliente)  modalSeleccionCliente.style.display = "none";

                const inputDoc = $("documento_cliente");
                if (inputDoc) inputDoc.value = doc;

            } catch (e) {
                console.error(e);
                alert("❌ No se pudo registrar el cliente: " + e.message);
            }
        });
    }

    if (btnClienteGenerico) {
        btnClienteGenerico.addEventListener("click", function () {
            documentoCliente       = "22222222222";
            nombreCliente          = "Consumidor";
            apellidoCliente        = "Final";
            correoCliente          = "sincorreo@factura.com";
            tipoPersonaCliente     = "1";
            tipoDocumentoCliente   = "3";
            municipioCliente       = "11001";
            tributoCliente         = "22";
            direccionCliente       = "SIN DIRECCIÓN";
            telefonoCliente        = "0000000000";
            fechaNacimientoCliente = "1900-01-01";
            nombreComercialCliente = "CONSUMIDOR FINAL";

            alert("🧾 Se usará 'Consumidor Final' para esta venta.");
            if (modalSeleccionCliente) modalSeleccionCliente.style.display = "none";
        });
    }

    if (cerrarModalSeleccion) {
        cerrarModalSeleccion.addEventListener("click", function () {
            if (modalSeleccionCliente) modalSeleccionCliente.style.display = "none";
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 9) Modal crédito (captura plazo + observaciones)
    // ─────────────────────────────────────────────────────────────
    if (confirmarCreditoVenta) {
        confirmarCreditoVenta.addEventListener("click", function () {
            const plazo = plazoCredito?.value || "";
            const obs   = (observacionesCreditoEl?.value || "").trim();

            if (!documentoCliente) {
                alert("Debes seleccionar un cliente válido para venta a crédito.");
                return;
            }
            observacionesCredito     = obs.length > 0 ? obs : "Sin observaciones";
            plazoCreditoSeleccionado = parseInt(plazo || "0", 10) || null;

            if (modalCreditoCliente) modalCreditoCliente.style.display = "none";
            alert("✅ Datos de crédito registrados. Ahora puedes finalizar la venta.");
        });
    }
    if (cerrarModalCredito) {
        cerrarModalCredito.addEventListener("click", function () {
            if (modalCreditoCliente) modalCreditoCliente.style.display = "none";
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 10) Agregar producto al carrito
    // ─────────────────────────────────────────────────────────────
    if (agregarProductoBtn) {
        agregarProductoBtn.addEventListener("click", function () {
            const nombre        = nombreProducto?.textContent || "";
            const cont_producto = nombreProducto?.dataset?.id || "";
            const precio        = parseInt(unformatNumber(precioProducto?.textContent || "0"));
            const cantidad      = parseInt(cantidadProducto?.value || "0");

            if (!nombre || isNaN(precio) || isNaN(cantidad) || cantidad <= 0) {
                alert("Debe seleccionar un producto válido y una cantidad mayor a 0.");
                return;
            }

            if (!documentoCliente) {
                alert("Debes registrar el documento del cliente antes de agregar productos.");
                if (modalSeleccionCliente) modalSeleccionCliente.style.display = "block";
                return;
            }

            carrito.push({ cont_producto, nombre, cantidad, precio });
            actualizarCarrito();

            if (buscarProducto)       buscarProducto.value = "";
            if (nombreProducto)       nombreProducto.textContent = "";
            if (disponibleProducto)   disponibleProducto.textContent = "";
            if (precioProducto)       precioProducto.textContent = "";
            if (cantidadProducto)     cantidadProducto.value = "";
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 11) Finalizar compra
    // ─────────────────────────────────────────────────────────────
    if (finalizarCompraBtn) {
        finalizarCompraBtn.addEventListener("click", function () {
            if (carrito.length === 0) { alert("El carrito está vacío."); return; }
            if (!metodoPago?.value)   { alert("Debe seleccionar un método de pago antes de continuar."); return; }

            const metodo = metodoPago.value;

            // Validaciones de cliente
            if (!documentoCliente || documentoCliente.trim() === "") {
                alert("⚠️ Debes seleccionar o registrar un cliente antes de continuar.");
                if (modalSeleccionCliente) modalSeleccionCliente.style.display = "block";
                return;
            }
            if (documentoCliente !== "22222222222") {
                if (!nombreCliente || !apellidoCliente || !correoCliente || !tipoPersonaCliente || !tipoDocumentoCliente || !municipioCliente || !tributoCliente) {
                    alert("⚠️ Faltan datos del cliente. Por favor verifica el formulario.");
                    return;
                }
            }

            // Totales y descuento
            const descuento      = parseFloat(inputDescuento?.value || "0") || 0;
            const totalOriginal  = parseInt(unformatNumber(totalVentaResumen?.textContent || "0")) || 0;
            let   totalPagar     = getTotalConDescuento();

            // 🔧 Efectivo / Pago parcial: lógica correcta
            let recibido = null, cambio = null;
            const parcialActivo = !!(document.getElementById("togglePagoParcial")?.checked);

            if (parcialActivo) {
                const m1Monto  = parseInt((document.getElementById("monto_parcial")?.value || "").replace(/\D/g, "")) || 0;
                const m1Metodo = metodoPago?.value || "";
                const m2Metodo = document.getElementById("metodo_pago2")?.value || "";
                const refParc  = (document.getElementById("ref_parcial")?.value || "").trim();
                const refResto = (document.getElementById("ref_resto")?.value || "").trim();
                const resto    = Math.max(0, totalPagar - m1Monto);

                if (!m1Metodo)                    { alert("Selecciona el método del pago parcial (principal)."); return; }
                if (!m2Metodo)                    { alert("Selecciona el método para el resto del pago."); return; }
                if (m1Metodo === m2Metodo)        { alert("El método restante no puede ser igual al método principal."); return; }
                if (m1Monto <= 0)                 { alert("El monto parcial debe ser mayor a 0."); return; }
                if (m1Monto > totalPagar)         { alert("El monto parcial no puede superar el total a pagar."); return; }
                if ((m1Metodo === "nequi" || m1Metodo === "transferencia") && !refParc) {
                    alert("Debes ingresar la referencia del pago parcial (NEQUI/TRANSFERENCIA).");
                    return;
                }
                if ((m2Metodo === "nequi" || m2Metodo === "transferencia") && !refResto) {
                    alert("Debes ingresar la referencia del resto (NEQUI/TRANSFERENCIA).");
                    return;
                }
                // Nota: No exigimos 'recibido' global ni calculamos 'cambio' aquí.
            } else {
                // Flujo tradicional (un solo método)
                if (metodo === "efectivo") {
                    const recibidoTexto = (inputRecibido?.value || "").replace(/\./g, "").replace(/\D/g, "");
                    recibido = parseInt(recibidoTexto || "0");
                    if (recibido < totalPagar) { alert("El monto recibido es inferior al total."); return; }
                    cambio = recibido - totalPagar;
                }
            }

            // Operador
            const documentoOperador = documentoOperadorInput?.value || "";
            if (!documentoOperador) { alert("Error: No se ha podido obtener el documento del operador."); return; }

            // Base del body a enviar
            const bodyData = {
                productos: carrito,
                metodo_pago: metodo,
                documento_operador: documentoOperador,
                estado: "activo",
                recibido: recibido,
                cambio: cambio,
                descuento_en_pesos: descuento,
                total_original: totalOriginal,
                total_con_descuento: totalPagar,
                documento_cliente: documentoCliente
            };

            // Datos completos cliente (si están disponibles)
            if (nombreCliente && apellidoCliente && correoCliente && tipoPersonaCliente && tipoDocumentoCliente && municipioCliente && tributoCliente) {
                bodyData.nombre_cliente   = nombreCliente;
                bodyData.apellido_cliente = apellidoCliente;
                bodyData.correo_cliente   = correoCliente;
                bodyData.tipo_persona     = tipoPersonaCliente;
                bodyData.tipo_documento   = tipoDocumentoCliente;
                bodyData.municipio_id     = municipioCliente;
                bodyData.tributo_id       = tributoCliente;
                bodyData.direccion        = direccionCliente || "SIN DIRECCIÓN";
                bodyData.celular          = telefonoCliente  || "0000000000";
                bodyData.fecha_nacimiento = fechaNacimientoCliente || "1900-01-01";
                bodyData.nombre_comercial = nombreComercialCliente || `${nombreCliente} ${apellidoCliente}`;
            }

            // Si es crédito, agrega datos
            if (metodo === "credito") {
                if (!plazoCreditoSeleccionado || !observacionesCredito) {
                    alert("Faltan los datos del crédito. Por favor verifica el plazo y las observaciones.");
                    return;
                }
                bodyData.plazo_credito = plazoCreditoSeleccionado;
                bodyData.observaciones = observacionesCredito;
            }

            // Si hay pago parcial activo, añade campos
            if (document.getElementById("togglePagoParcial")?.checked) {
                const m1Monto   = parseInt((document.getElementById("monto_parcial")?.value || "").replace(/\D/g, "")) || 0;
                const m1Metodo  = metodoPago?.value || "";
                const m2Metodo  = document.getElementById("metodo_pago2")?.value || "";
                const resto     = Math.max(0, totalPagar - m1Monto);

                bodyData.pago_parcial_activo   = true;
                bodyData.pago_parcial_monto    = m1Monto;
                bodyData.pago_parcial_metodo   = m1Metodo;
                bodyData.pago_parcial_ref      = (document.getElementById("ref_parcial")?.value || "");
                bodyData.pago_resto_monto      = resto;
                bodyData.pago_resto_metodo     = m2Metodo;
                bodyData.pago_resto_ref        = (document.getElementById("ref_resto")?.value || "");
            }

            console.log("Datos a enviar:", bodyData);

            fetch("registrar_venta.php", {
                method: "POST",
                headers: { "Content-Type": "application/json", "Accept": "application/json" },
                credentials: "include",
                body: JSON.stringify(bodyData)
            })
            .then(async response => {
                const text = await response.text();
                try {
                    const data = JSON.parse(text);
                    if (data.success) {
                        localStorage.removeItem("carrito");
                        sessionStorage.setItem("limpiarCarrito", "true");
                        alert(data.success);
                        window.location.href = "ver_ventas.php";
                    } else if (data.error) {
                        alert(data.error);
                    } else {
                        alert("Respuesta inesperada del servidor.");
                    }
                } catch (e) {
                    console.error("⚠ Respuesta no JSON:", text);
                    alert("Error inesperado en la respuesta del servidor:\n" + text);
                }
            })
            .catch(err => {
                console.error(err);
                alert("No fue posible registrar la venta. Intenta nuevamente.");
            });
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 12) Auto-apertura de modal cliente al iniciar (si no hay cliente)
    // ─────────────────────────────────────────────────────────────
    actualizarCarrito();
    setTimeout(() => {
        if (!documentoCliente && modalSeleccionCliente) {
            modalSeleccionCliente.style.display = "block";
        }
    }, 120);
});
