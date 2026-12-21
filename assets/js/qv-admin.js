function qvPreservarAltura(query, label) {
	const q = String(query || "").trim();
	const lbl = String(label || "").trim();
	if (!q || !lbl) return lbl;
	const primera = q.split(",")[0].trim();
	const m = primera.match(/\b(\d{1,5})\s*$/);
	if (!m) return lbl;
	const numero = m[1];
	if (new RegExp("\\b" + numero + "\\b").test(lbl)) return lbl;
	const primerTramo = lbl.split(",")[0];
	if (/\d/.test(primerTramo)) return lbl;
	return lbl.replace(/^([^,]+)/, "$1 " + numero);
}

jQuery(function($){

	// Inicialización del sistema al cargar la página
	qvEsperarMapasAdmin();

	// Registrar listeners globales para cambios en inputs clave
	["qv_origen", "qv_destino", "qv_importe_km"].forEach(id => {
		const el = document.getElementById(id);
		if (el) el.addEventListener("change", calcularResumen);
	});

	// TARIFA PLANA: al activarla se deshabilita el importe por km
	const tarifaPlanaCheck = document.getElementById("qv_tarifa_plana");
	const tarifaPlanaMonto = document.getElementById("qv_tarifa_plana_monto");
	if (tarifaPlanaCheck) {
		const actualizarEstadoTarifaPlana = function(){
			const activa = tarifaPlanaCheck.checked;
			const importeKmEl = document.getElementById("qv_importe_km");
			if (importeKmEl) importeKmEl.disabled = activa;
			if (tarifaPlanaMonto) tarifaPlanaMonto.disabled = !activa;
		};
		tarifaPlanaCheck.addEventListener("change", function(){
			actualizarEstadoTarifaPlana();
			calcularResumen();
		});
		if (tarifaPlanaMonto) tarifaPlanaMonto.addEventListener("input", calcularResumen);
		// Aplicar el estado guardado al cargar (p. ej. al reabrir un viaje ya tildado)
		actualizarEstadoTarifaPlana();
	}

	// Escuchar cambios dinámicos en la tabla de gastos extra
	document.body.addEventListener("input", e => {
		if (e.target.name && e.target.name.includes("gastos_extra")) {
			calcularResumen();
		}
	});

	// GASTOS EXTRA: añadir y eliminar filas (delegación en document, funciona siempre)
	$(document).on('click', '#add-gasto-extra', function(){
		const $tbody = $('#qvGastosExtraTable tbody');
		if (!$tbody.length) return;
		const index = $tbody.find('tr').length;
		$tbody.append(
			'<tr>' +
			'<td><input type="text" name="gastos_extra[' + index + '][descripcion]" value="" /></td>' +
			'<td><input type="number" step="0.01" name="gastos_extra[' + index + '][importe]" value="" /></td>' +
			'<td><button type="button" class="remove-row">🗑️</button></td>' +
			'</tr>'
		);
		calcularResumen();
	});

	$(document).on('click', '.remove-row', function(){
		$(this).closest('tr').remove();
		// Renumerar índices para que el guardado quede limpio y sin colisiones
		$('#qvGastosExtraTable tbody tr').each(function(i){
			$(this).find('input').attr('name', function(){
				return this.name.replace(/gastos_extra\[\d+\]/, 'gastos_extra[' + i + ']');
			});
		});
		calcularResumen();
	});

	// ---------------------------------------------------
	// CAMBIO DINÁMICO DE EMPRESA (Precios + Pasajeros)
	// ---------------------------------------------------
	
	// Guardamos el importe con el que abrió el formulario (el default de ajustes)
	const $importeInput = $('#qv_importe_km');
	const importeInicial = $importeInput.val();

	$('#qv_empresa').on('change', function(){
		const empresaID = $(this).val();

		// 1. MODIFICACIÓN: Actualizar el importe por KM SOLO si la empresa tiene uno propio
		const optionSeleccionada = $(this).find('option:selected');
		const nuevoImporte = optionSeleccionada.attr('data-importe-km');

		// Si la empresa tiene un importe personalizado cargado (no está vacío ni es undefined)
		if (nuevoImporte !== undefined && nuevoImporte !== '') {
			$importeInput.val(nuevoImporte);
		} else {
			// Si la empresa NO tiene importe personalizado, restauramos el importe general de ajustes
			const importeGeneral = $(this).data('importe-general');
			$importeInput.val(importeGeneral !== undefined && importeGeneral !== '' ? importeGeneral : importeInicial);
		}
		
		// Actualizar el texto del resumen lateral con el valor que quedó definido
		const valorActual = $importeInput.val();
		const $importeDisplay = $('#qv-importe-km-display');
		if ($importeDisplay.length && valorActual) {
			const numImporte = parseFloat(valorActual.replace(',', '.'));
			$importeDisplay.text(isNaN(numImporte) ? valorActual : numImporte.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
		}

		// Disparar el cálculo completo del viaje
		calcularResumen();

		// 2. Filtrado dinámico de pasajeros (AJAX)
		const $select = $('select[name="qv_pasajero"]');

		if (!empresaID) {
			$select.empty().append('<option value="">-- Seleccionar pasajero --</option>').prop('disabled', true);
			return;
		}

		$.post(qvAjax.ajaxurl, {
			action: 'qv_filtrar_pasajeros',
			nonce: qvAjax.nonce,
			empresa_id: empresaID
		}, function(response){
			if (!response.success) return;

			const pasajeros = response.data;

			$select.empty();
			$select.append('<option value="">-- Seleccionar pasajero --</option>');

			pasajeros.forEach(p => {
				$select.append(`<option value="${p.id}">${p.name}</option>`);
			});

			$select.prop('disabled', false);
		});
	});

});

// ---------------------------------------------------
// FUNCIONES GLOBALES (Mantienen Vanilla JS independiente)
// ---------------------------------------------------

// Inicializa el autocompletado y el cálculo según el proveedor de mapas configurado
function qvIniciarMapasAdmin() {
	const provider = (window.qvAjax && qvAjax.provider) || "google";

	if (provider === "osm") {
		initOsmAutocomplete();
		calcularResumen();
		return true;
	}

	if (typeof google !== "undefined" && google.maps && google.maps.places) {
		initAutocomplete();
		calcularResumen(); // Calcular al cargar si ya hay datos previos
		return true;
	}
	return false;
}

let qvIntentosMapaAdmin = 0;

function qvEsperarMapasAdmin() {
	if (qvIniciarMapasAdmin()) return;
	// Reintentar hasta que la API asíncrona termine de cargar (máximo ~9 segundos)
	qvIntentosMapaAdmin++;
	if (qvIntentosMapaAdmin > 60) {
		// Sin mapas disponibles: al menos recalcular tarifa plana / gastos extra
		calcularResumen();
		return;
	}
	setTimeout(qvEsperarMapasAdmin, 150);
}

function initAutocomplete() {
	const origenInput = document.getElementById("qv_origen");
	const destinoInput = document.getElementById("qv_destino");
	const country = String((window.qvAjax && qvAjax.country) || "").trim().toLowerCase();
	const autocompleteOpts = {};
	if (country) {
		autocompleteOpts.componentRestrictions = { country: country };
	}

	if (origenInput) {
		const autocompleteOrigen = new google.maps.places.Autocomplete(origenInput, autocompleteOpts);
		autocompleteOrigen.addListener("place_changed", function() {
			const place = autocompleteOrigen.getPlace();
			if (place.geometry) {
				document.getElementById("qv_origen_lat").value = place.geometry.location.lat();
				document.getElementById("qv_origen_lng").value = place.geometry.location.lng();
				document.getElementById("qv_origen").value = place.formatted_address;
				calcularResumen();
			}
		});
	}

	if (destinoInput) {
		const autocompleteDestino = new google.maps.places.Autocomplete(destinoInput, autocompleteOpts);
		autocompleteDestino.addListener("place_changed", function() {
			const place = autocompleteDestino.getPlace();
			if (place.geometry) {
				document.getElementById("qv_destino_lat").value = place.geometry.location.lat();
				document.getElementById("qv_destino_lng").value = place.geometry.location.lng();
				document.getElementById("qv_destino").value = place.formatted_address;
				calcularResumen();
			}
		});
	}

	// Recalcular si cambia el importe por km manualmente (Admin editando)
	const importeKmInput = document.getElementById("qv_importe_km");
	if (importeKmInput) {
		importeKmInput.addEventListener("input", calcularResumen);
	}
}

/* Redondeo hacia arriba con protección contra errores de punto flotante (igual que PHP) */
function qvCeil(valor) {
	return Math.ceil(Math.round(valor * 1e6) / 1e6);
}

/* Secuencia para descartar respuestas asíncronas viejas */
let qvCalculoSeq = 0;

function calcularResumen() {
	// TARIFA PLANA: importe fijo, ignora distancia e importe por km
	const tarifaPlanaCheck = document.getElementById("qv_tarifa_plana");
	const tarifaPlanaMonto = document.getElementById("qv_tarifa_plana_monto");

	if (tarifaPlanaCheck && tarifaPlanaCheck.checked) {
		const monto = parseFloat(String(tarifaPlanaMonto ? tarifaPlanaMonto.value : '').replace(',', '.'));
		const montoValido = !isNaN(monto) && monto > 0;

		/* Gastos extra (siguen funcionando de forma normal) */
		let gastosExtras = 0;
		document.querySelectorAll('#qvGastosExtraTable input[name*="[importe]"]').forEach(input => {
			const valor = parseFloat(String(input.value).replace(',', '.'));
			if (!isNaN(valor)) gastosExtras += valor;
		});
		gastosExtras = qvCeil(gastosExtras);

		const base = montoValido ? monto : 0;
		const totalGeneral = qvCeil(base + gastosExtras);

		/* Visuales */
		const totalContainer = document.querySelector(".qv-resumen-total");
		if (totalContainer) totalContainer.innerHTML = `<strong>Total:</strong> $${totalGeneral.toLocaleString('es-AR')}`;

		const importeEstimadoSpan = document.getElementById("qv-importe");
		if (importeEstimadoSpan) importeEstimadoSpan.textContent = montoValido ? monto.toLocaleString('es-AR', { maximumFractionDigits: 2 }) : '0';

		const adicionalElemento = document.getElementById("qv-adicional");
		if (adicionalElemento) adicionalElemento.style.display = "none";
		const adicionalHidden = document.getElementById("_qv_adicional_aplicado");
		if (adicionalHidden) adicionalHidden.value = "0";

		const distanciaSpan = document.getElementById("qv-distancia");
		if (distanciaSpan) distanciaSpan.textContent = "Tarifa plana";

		/* Hidden inputs */
		const importeInputHidden = document.getElementById("qv_importe_input");
		const totalGeneralInput = document.querySelector('input[name="qv_total_general"]');
		if (importeInputHidden) importeInputHidden.value = base;
		if (totalGeneralInput) totalGeneralInput.value = totalGeneral;
		return;
	}

	const origen = document.getElementById("qv_origen")?.value;
	const destino = document.getElementById("qv_destino")?.value;
	const importeKmInput = document.querySelector('input[name="qv_importe_km"]');

	if (!origen || !destino || !importeKmInput) return;

	const importeKm = parseFloat(String(importeKmInput.value).replace(',', '.'));
	if (isNaN(importeKm)) return;

	const seq = ++qvCalculoSeq;

	/* Proveedor OpenStreetMap: distancia vía OSRM (AJAX) */
	if ((window.qvAjax && qvAjax.provider) === "osm") {
		qvCalcularRutaOsm(importeKm);
		return;
	}

	if (typeof google === "undefined" || !google.maps || !google.maps.DistanceMatrixService) {
		return;
	}

	const service = new google.maps.DistanceMatrixService();
	service.getDistanceMatrix(
	{
		origins: [origen],
		destinations: [destino],
		travelMode: google.maps.TravelMode.DRIVING,
		unitSystem: google.maps.UnitSystem.METRIC
	},
	function (response, status) {
		if (status !== "OK") {
			console.error("Error en DistanceMatrix:", status);
			return;
		}
		if (seq !== qvCalculoSeq) return; // respuesta vieja
		const element = response.rows[0].elements[0];
		if (!element || element.status !== "OK") {
			console.error("No se pudo calcular la distancia:", element && element.status);
			return;
		}
		qvAplicarCalculo(Math.round(element.distance.value) / 1000, element.distance.text, importeKm);
	});
}

/* ------------------------------------------------------------------
 * Aplica el cálculo de importe/total con una distancia ya resuelta,
 * sin importar el proveedor (Google Distance Matrix u OSRM).
 * ------------------------------------------------------------------ */
function qvAplicarCalculo(distanciaKm, distanciaTexto, importeKm) {
	const resumenEl = document.getElementById("qvResumen");

	/* Adicional configurado en Ajustes > Tarifas (no el valor guardado del viaje) */
	let adicionalNum = resumenEl ? parseFloat(resumenEl.dataset.adicionalViajeCorto) : 0;
	if (isNaN(adicionalNum) || adicionalNum < 0) adicionalNum = 0;

	/* Umbral de viaje corto configurable */
	let umbralKm = resumenEl ? parseFloat(resumenEl.dataset.umbralViajeCorto) : NaN;
	if (isNaN(umbralKm) || umbralKm <= 0) umbralKm = 10;

	/* Gastos extra */
	let gastosExtras = 0;
	document.querySelectorAll('#qvGastosExtraTable input[name*="[importe]"]').forEach(input => {
		const valor = parseFloat(String(input.value).replace(',', '.'));
		if (!isNaN(valor)) gastosExtras += valor;
	});
	gastosExtras = qvCeil(gastosExtras);

	/* Cálculos (misma fórmula que el servidor) */
	const importeBase = qvCeil(distanciaKm * importeKm); // ceil(distancia × importe/km)
	const adicionalAplicado = distanciaKm <= umbralKm ? adicionalNum : 0;
	const totalGeneral = qvCeil(importeBase + gastosExtras + adicionalAplicado);

			/* Referencias visuales en el DOM */
			const distanciaSpan = document.getElementById("qv-distancia");
			const importeKmDisplay = document.getElementById("qv-importe-km-display");
			const importeEstimadoSpan = document.getElementById("qv-importe");
			const totalContainer = document.querySelector(".qv-resumen-total");
			const adicionalElemento = document.getElementById("qv-adicional");
			const adicionalValorSpan = document.getElementById("qv-adicional-valor");

			/* Actualizar visuales */
			if (distanciaSpan) distanciaSpan.textContent = distanciaTexto;
			
			// Cambiado a 2 decimales fijos por si hay centavos en el precio del KM (ej: $150.50)
			if (importeKmDisplay) {
				importeKmDisplay.textContent = importeKm.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			}

			/* Importe estimado = SOLO distancia * importe/km (redondeado hacia arriba) */
			if (importeEstimadoSpan) {
				importeEstimadoSpan.textContent = importeBase.toLocaleString('es-AR');
			}

			/* Mostrar/ocultar adicional y su valor */
			if (adicionalElemento) {
				if (adicionalAplicado > 0) {
					adicionalElemento.style.display = "";
					if (adicionalValorSpan) adicionalValorSpan.textContent = adicionalAplicado.toLocaleString('es-AR', { maximumFractionDigits: 2 });
				} else {
					adicionalElemento.style.display = "none";
					if (adicionalValorSpan) adicionalValorSpan.textContent = "0";
				}
			}

			/* Total general (importe estimado + gastos extra + adicional) */
			if (totalContainer) {
				totalContainer.innerHTML = `<strong>Total:</strong> $${totalGeneral.toLocaleString('es-AR')}`;
			}

			/* Actualizar hidden inputs para guardar en la base de datos */
			const distanciaInput = document.getElementById("qv_distancia_input");
			const importeInputHidden = document.getElementById("qv_importe_input");
			const totalGeneralInput = document.querySelector('input[name="qv_total_general"]');
			const adicionalHidden = document.getElementById("_qv_adicional_aplicado");
			if (distanciaInput) distanciaInput.value = distanciaKm.toFixed(3);
			if (importeInputHidden) importeInputHidden.value = importeBase;
			if (adicionalHidden) adicionalHidden.value = adicionalAplicado;
			/* Fijar el total general para que se guarde de una al publicar/actualizar */
			if (totalGeneralInput) totalGeneralInput.value = totalGeneral;

}

/* ------------------------------------------------------------------
 * OpenStreetMap: autocompletado con Nominatim y ruta con OSRM (AJAX)
 * ------------------------------------------------------------------ */
let qvOsmRutaCache = { key: null, km: null, texto: null };
let qvOsmRutaEnCurso = null;

function qvObtenerCoordenadasOsm() {
	const olat = parseFloat(document.getElementById("qv_origen_lat")?.value);
	const olng = parseFloat(document.getElementById("qv_origen_lng")?.value);
	const dlat = parseFloat(document.getElementById("qv_destino_lat")?.value);
	const dlng = parseFloat(document.getElementById("qv_destino_lng")?.value);
	if (isNaN(olat) || isNaN(olng) || isNaN(dlat) || isNaN(dlng)) return null;
	if (!olat || !olng || !dlat || !dlng) return null;
	return { olat, olng, dlat, dlng };
}

function qvCalcularRutaOsm(importeKm) {
	const coords = qvObtenerCoordenadasOsm();
	if (!coords) return;

	const key = [coords.olat, coords.olng, coords.dlat, coords.dlng].join(",");
	if (qvOsmRutaCache.key === key && qvOsmRutaCache.km !== null) {
		qvAplicarCalculo(qvOsmRutaCache.km, qvOsmRutaCache.texto, importeKm);
		return;
	}
	if (qvOsmRutaEnCurso === key) return;
	if (!window.qvAjax || !qvAjax.mapNonce) return;

	qvOsmRutaEnCurso = key;
	const body = new FormData();
	body.append("action", "qv_mapa_route");
	body.append("nonce", qvAjax.mapNonce);
	body.append("origin_lat", coords.olat);
	body.append("origin_lng", coords.olng);
	body.append("dest_lat", coords.dlat);
	body.append("dest_lng", coords.dlng);

	fetch(qvAjax.ajaxurl, { method: "POST", credentials: "same-origin", body })
		.then(r => r.json())
		.then(res => {
			if (qvOsmRutaEnCurso === key) qvOsmRutaEnCurso = null;
			if (!res || !res.success || !res.data) {
				console.error("No se pudo calcular la ruta OSM:", res && res.data);
				return;
			}
			const km = Math.round(res.data.distance) / 1000;
			const texto = km.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + " km";
			qvOsmRutaCache = { key, km, texto };

			/* Aplicar solo si las coordenadas actuales siguen siendo las mismas */
			const actuales = qvObtenerCoordenadasOsm();
			const keyActual = actuales ? [actuales.olat, actuales.olng, actuales.dlat, actuales.dlng].join(",") : null;
			if (keyActual !== key) return;

			const importeActualInput = document.querySelector('input[name="qv_importe_km"]');
			const importeActual = importeActualInput ? parseFloat(String(importeActualInput.value).replace(',', '.')) : importeKm;
			qvAplicarCalculo(km, texto, isNaN(importeActual) ? importeKm : importeActual);
		})
		.catch(err => {
			if (qvOsmRutaEnCurso === key) qvOsmRutaEnCurso = null;
			console.error("Error al calcular la ruta OSM:", err);
		});
}

function initOsmAutocomplete() {
	["qv_origen", "qv_destino"].forEach(function(id, idx) {
		const input = document.getElementById(id);
		if (!input) return;

		const latId = idx === 0 ? "qv_origen_lat" : "qv_destino_lat";
		const lngId = idx === 0 ? "qv_origen_lng" : "qv_destino_lng";
		const wrap = input.parentNode;
		if (wrap) wrap.style.position = "relative";

		const list = document.createElement("ul");
		list.className = "qv-osm-suggestions";
		list.style.display = "none";
		if (wrap) wrap.appendChild(list);

		let timer = null;
		let lastQuery = "";
		/* Si el viaje ya tiene coordenadas guardadas, la dirección actual es el label elegido */
		const latInicial = document.getElementById(latId);
		const lngInicial = document.getElementById(lngId);
		let selectedLabel = (input.value.trim() && latInicial && latInicial.value && lngInicial && lngInicial.value) ? input.value.trim() : "";
		input.setAttribute("autocomplete", "off");

		function cerrar() {
			list.style.display = "none";
			list.innerHTML = "";
		}

		function elegir(item) {
			const label = qvPreservarAltura(input.value, item.label);
			input.value = label;
			selectedLabel = label;
			const latInput = document.getElementById(latId);
			const lngInput = document.getElementById(lngId);
			if (latInput) latInput.value = item.lat;
			if (lngInput) lngInput.value = item.lng;
			cerrar();
			calcularResumen();
		}

		input.addEventListener("input", function() {
			const q = input.value.trim();
			clearTimeout(timer);
			// Si editó una dirección ya elegida, invalidar coordenadas anteriores
			if (selectedLabel && input.value !== selectedLabel) {
				selectedLabel = "";
				const li = document.getElementById(latId);
				const ln = document.getElementById(lngId);
				if (li) li.value = "";
				if (ln) ln.value = "";
				// Sin coordenadas válidas ya no corresponde la distancia/importe anteriores
				qvLimpiarCalculo();
			}
			if (q.length < 3) { cerrar(); return; }
			if (q === lastQuery) return;

			timer = setTimeout(function() {
				lastQuery = q;
				if (!window.qvAjax || !qvAjax.mapNonce) return;
				const body = new FormData();
				body.append("action", "qv_mapa_geocode");
				body.append("nonce", qvAjax.mapNonce);
				body.append("q", q);
				fetch(qvAjax.ajaxurl, { method: "POST", credentials: "same-origin", body })
					.then(r => r.json())
					.then(res => {
						if (input.value.trim() !== q) return; // descartar respuestas viejas
						list.innerHTML = "";
						if (!res || !res.success || !res.data || !res.data.length) { cerrar(); return; }
						res.data.forEach(function(item) {
							const li = document.createElement("li");
							li.textContent = item.label;
							li.addEventListener("mousedown", function(e) { e.preventDefault(); elegir(item); });
							list.appendChild(li);
						});
						list.style.display = "block";
					})
					.catch(err => console.error("Error de geocodificación OSM:", err));
			}, 350);
		});

		input.addEventListener("blur", function() { setTimeout(cerrar, 150); });
	});

	// Recalcular si cambia el importe por km manualmente (admin editando)
	const importeKmInput = document.getElementById("qv_importe_km");
	if (importeKmInput) {
		importeKmInput.addEventListener("input", calcularResumen);
	}
}
/* ------------------------------------------------------------------
 * Limpia el cálculo cuando se invalida la ubicación (dirección editada
 * sin elegir una sugerencia con coordenadas).
 * ------------------------------------------------------------------ */
function qvLimpiarCalculo() {
	const distanciaInput = document.getElementById("qv_distancia_input");
	const importeInput = document.getElementById("qv_importe_input");
	const adicionalHidden = document.getElementById("_qv_adicional_aplicado");
	const distanciaSpan = document.getElementById("qv-distancia");
	const importeSpan = document.getElementById("qv-importe");
	const adicionalElemento = document.getElementById("qv-adicional");
	const adicionalSpan = document.getElementById("qv-adicional-valor");
	const totalContainer = document.querySelector(".qv-resumen-total");
	const totalGeneralInput = document.querySelector('input[name="qv_total_general"]');

	let gastosExtras = 0;
	document.querySelectorAll('#qvGastosExtraTable input[name*="[importe]"]').forEach(input => {
		const valor = parseFloat(String(input.value).replace(',', '.'));
		if (!isNaN(valor)) gastosExtras += valor;
	});
	gastosExtras = qvCeil(gastosExtras);

	/* Si hay tarifa plana activa, el total sigue siendo tarifa fija + gastos */
	const tarifaPlanaCheck = document.getElementById("qv_tarifa_plana");
	let base = 0;
	if (tarifaPlanaCheck && tarifaPlanaCheck.checked) {
		const montoInput = document.getElementById("qv_tarifa_plana_monto");
		const monto = parseFloat(String(montoInput ? montoInput.value : '').replace(',', '.'));
		base = (!isNaN(monto) && monto > 0) ? monto : 0;
	}

	const total = qvCeil(base + gastosExtras);

	if (distanciaInput) distanciaInput.value = "0";
	if (importeInput) importeInput.value = base;
	if (adicionalHidden) adicionalHidden.value = "0";
	if (distanciaSpan) distanciaSpan.textContent = tarifaPlanaCheck && tarifaPlanaCheck.checked ? "Tarifa plana" : "-";
	if (importeSpan) importeSpan.textContent = base.toLocaleString('es-AR', { maximumFractionDigits: 2 });
	if (adicionalSpan) adicionalSpan.textContent = "0";
	if (adicionalElemento) adicionalElemento.style.display = "none";
	if (totalContainer) totalContainer.innerHTML = `<strong>Total:</strong> $${total.toLocaleString('es-AR')}`;
	if (totalGeneralInput) totalGeneralInput.value = total;
}
