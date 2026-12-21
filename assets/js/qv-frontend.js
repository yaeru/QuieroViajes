(function () {
	"use strict";

	const qvCeil = (valor) => Math.ceil(Math.round(valor * 1e6) / 1e6);

	function qvData() {
		return window.qvFrontData || {};
	}

	function qvEl(id) {
		return document.getElementById(id);
	}

	/**
	 * Si el usuario escribió una altura (ej. 1875) y el geocodificador gratuito
	 * la omite en la etiqueta sugerida, la conserva al inicio de la dirección.
	 */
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

	function qvIniciar() {
		const form = qvEl("qvSolicitudForm");
		if (!form) return;

		const data = qvData();
		const provider = data.provider || "google";
		const googleListo =
			provider === "google" &&
			typeof google !== "undefined" &&
			google.maps &&
			google.maps.places &&
			google.maps.DistanceMatrixService;

		if (googleListo) {
			iniciarGoogle();
		} else {
			iniciarOsm();
		}
	}

	function qvResetearEstimacion(mensaje) {
		const distanciaTexto = qvEl("qvf-distancia-text");
		const importeTexto = qvEl("qvf-importe-text");
		const nota = qvEl("qvf-estimate-note");
		const hidden = qvEl("qvf_distancia");
		if (distanciaTexto) distanciaTexto.textContent = "— km";
		if (importeTexto) importeTexto.textContent = "—";
		if (nota) nota.textContent = mensaje || "Seleccioná origen y destino para calcular la distancia.";
		if (hidden) hidden.value = "0";
	}

	function qvAplicarDistancia(km) {
		if (!km || km <= 0) {
			qvResetearEstimacion("No se pudo calcular la distancia para esas direcciones.");
			return;
		}

		const data = qvData();
		const importeKm = Number(data.importeKm) || 0;
		const adicionalCfg = Number(data.adicional) || 0;
		let umbral = Number(data.umbral);
		if (!umbral || umbral <= 0) umbral = 10;

		const base = qvCeil(km * importeKm);
		const adicional = km <= umbral && adicionalCfg > 0 ? adicionalCfg : 0;
		const total = qvCeil(base + adicional);

		const distanciaTexto = qvEl("qvf-distancia-text");
		const importeTexto = qvEl("qvf-importe-text");
		const nota = qvEl("qvf-estimate-note");
		const hidden = qvEl("qvf_distancia");

		if (distanciaTexto) {
			distanciaTexto.textContent =
				km.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + " km";
		}
		if (importeTexto) {
			importeTexto.textContent =
				"$ " + total.toLocaleString("es-AR", { maximumFractionDigits: 2 });
		}
		if (hidden) hidden.value = km.toFixed(3);

		if (nota) {
			if (adicional > 0) {
				nota.textContent =
					"Importe base $" +
					base.toLocaleString("es-AR", { maximumFractionDigits: 2 }) +
					" + adicional por viaje corto $" +
					adicional.toLocaleString("es-AR", { maximumFractionDigits: 2 }) +
					".";
			} else {
				nota.textContent = "Distancia calculada sobre ruta en auto.";
			}
		}
	}

	/* ------------------------------------------------------------------
	 * OpenStreetMap: Nominatim (sugerencias) + OSRM (ruta) por AJAX
	 * ------------------------------------------------------------------ */
	function iniciarOsm() {
		const data = qvData();
		const campos = [
			{ id: "qvf_origen", latId: "qvf_origen_lat", lngId: "qvf_origen_lng" },
			{ id: "qvf_destino", latId: "qvf_destino_lat", lngId: "qvf_destino_lng" },
		];

		const rutaCache = {};
		let rutaEnCurso = null;

		function coordsActuales() {
			const olat = parseFloat(qvEl("qvf_origen_lat")?.value);
			const olng = parseFloat(qvEl("qvf_origen_lng")?.value);
			const dlat = parseFloat(qvEl("qvf_destino_lat")?.value);
			const dlng = parseFloat(qvEl("qvf_destino_lng")?.value);
			if (isNaN(olat) || isNaN(olng) || isNaN(dlat) || isNaN(dlng)) return null;
			if (!olat || !olng || !dlat || !dlng) return null;
			return { olat, olng, dlat, dlng };
		}

		function actualizarRuta() {
			const coords = coordsActuales();
			if (!coords) {
				qvResetearEstimacion();
				return;
			}

			const key = [coords.olat, coords.olng, coords.dlat, coords.dlng].join(",");
			if (rutaCache[key]) {
				qvAplicarDistancia(rutaCache[key]);
				return;
			}
			if (rutaEnCurso === key) return;
			if (!data.ajaxurl || !data.mapNonce) return;

			rutaEnCurso = key;
			const nota = qvEl("qvf-estimate-note");
			if (nota) nota.textContent = "Calculando distancia…";

			const body = new FormData();
			body.append("action", "qv_mapa_route");
			body.append("nonce", data.mapNonce);
			body.append("origin_lat", coords.olat);
			body.append("origin_lng", coords.olng);
			body.append("dest_lat", coords.dlat);
			body.append("dest_lng", coords.dlng);

			fetch(data.ajaxurl, { method: "POST", credentials: "same-origin", body })
				.then((r) => r.json())
				.then((res) => {
					if (rutaEnCurso === key) rutaEnCurso = null;
					if (!res || !res.success || !res.data) {
						qvResetearEstimacion("No se pudo calcular la distancia. Podés enviar la solicitud igual.");
						return;
					}
					const km = Math.round(res.data.distance) / 1000;
					rutaCache[key] = km;

					const actuales = coordsActuales();
					const keyActual = actuales
						? [actuales.olat, actuales.olng, actuales.dlat, actuales.dlng].join(",")
						: null;
					if (keyActual !== key) return;
					qvAplicarDistancia(km);
				})
				.catch(() => {
					if (rutaEnCurso === key) rutaEnCurso = null;
					qvResetearEstimacion("No se pudo calcular la distancia. Podés enviar la solicitud igual.");
				});
		}

		campos.forEach(function (campo) {
			const input = qvEl(campo.id);
			if (!input) return;

			const wrap = input.closest(".qv-autocomplete-field") || input.parentNode;
			if (wrap) wrap.style.position = "relative";

			const list = document.createElement("ul");
			list.className = "qv-front-suggestions";
			list.style.display = "none";
			if (wrap) wrap.appendChild(list);

			let timer = null;
			let lastQuery = "";
			let selectedLabel = "";

			function cerrar() {
				list.style.display = "none";
				list.innerHTML = "";
			}

			function limpiarCoordenadas() {
				const latInput = qvEl(campo.latId);
				const lngInput = qvEl(campo.lngId);
				if (latInput) latInput.value = "";
				if (lngInput) lngInput.value = "";
				qvResetearEstimacion();
			}

			function elegir(item) {
				const label = qvPreservarAltura(input.value, item.label);
				input.value = label;
				selectedLabel = label;
				const latInput = qvEl(campo.latId);
				const lngInput = qvEl(campo.lngId);
				if (latInput) latInput.value = item.lat;
				if (lngInput) lngInput.value = item.lng;
				cerrar();
				actualizarRuta();
			}

			input.addEventListener("input", function () {
				const q = input.value.trim();
				clearTimeout(timer);

				if (selectedLabel && input.value !== selectedLabel) {
					selectedLabel = "";
					limpiarCoordenadas();
				}

				if (q.length < 3) {
					cerrar();
					return;
				}
				if (q === lastQuery) return;

				timer = setTimeout(function () {
					lastQuery = q;
					if (!data.ajaxurl || !data.mapNonce) return;

					const body = new FormData();
					body.append("action", "qv_mapa_geocode");
					body.append("nonce", data.mapNonce);
					body.append("q", q);

					fetch(data.ajaxurl, { method: "POST", credentials: "same-origin", body })
						.then((r) => r.json())
						.then((res) => {
							if (input.value.trim() !== q) return;
							list.innerHTML = "";
							if (!res || !res.success || !res.data || !res.data.length) {
								cerrar();
								return;
							}
							res.data.forEach(function (item) {
								const li = document.createElement("li");
								li.textContent = item.label;
								li.addEventListener("mousedown", function (e) {
									e.preventDefault();
									elegir(item);
								});
								li.addEventListener("touchstart", function (e) {
									e.preventDefault();
									elegir(item);
								}, { passive: false });
								list.appendChild(li);
							});
							list.style.display = "block";
						})
						.catch(function () {
							cerrar();
						});
				}, 350);
			});

			input.addEventListener("blur", function () {
				setTimeout(cerrar, 150);
			});
		});
	}

	/* ------------------------------------------------------------------
	 * Google Maps: Places Autocomplete + Distance Matrix
	 * ------------------------------------------------------------------ */
	function iniciarGoogle() {
		let seq = 0;

		function actualizarGoogle() {
			const olat = parseFloat(qvEl("qvf_origen_lat")?.value);
			const olng = parseFloat(qvEl("qvf_origen_lng")?.value);
			const dlat = parseFloat(qvEl("qvf_destino_lat")?.value);
			const dlng = parseFloat(qvEl("qvf_destino_lng")?.value);

			if (isNaN(olat) || isNaN(olng) || isNaN(dlat) || isNaN(dlng)) {
				qvResetearEstimacion();
				return;
			}

			const mySeq = ++seq;
			const service = new google.maps.DistanceMatrixService();
			service.getDistanceMatrix(
				{
					origins: [new google.maps.LatLng(olat, olng)],
					destinations: [new google.maps.LatLng(dlat, dlng)],
					travelMode: google.maps.TravelMode.DRIVING,
					unitSystem: google.maps.UnitSystem.METRIC,
				},
				function (response, status) {
					if (mySeq !== seq) return;
					if (status !== "OK") {
						qvResetearEstimacion("No se pudo calcular la distancia. Podés enviar la solicitud igual.");
						return;
					}
					const element = response.rows[0] && response.rows[0].elements[0];
					if (!element || element.status !== "OK") {
						qvResetearEstimacion("No se pudo calcular la distancia. Podés enviar la solicitud igual.");
						return;
					}
					qvAplicarDistancia(Math.round(element.distance.value) / 1000);
				}
			);
		}

		const campos = [
			{ id: "qvf_origen", latId: "qvf_origen_lat", lngId: "qvf_origen_lng" },
			{ id: "qvf_destino", latId: "qvf_destino_lat", lngId: "qvf_destino_lng" },
		];

		campos.forEach(function (campo) {
			const input = qvEl(campo.id);
			if (!input) return;

			const country = String(qvData().country || "").trim().toLowerCase();
			const autocompleteOpts = { fields: ["formatted_address", "geometry", "name"] };
			if (country) {
				autocompleteOpts.componentRestrictions = { country: country };
			}
			const autocomplete = new google.maps.places.Autocomplete(input, autocompleteOpts);

			let selectedLabel = "";

			autocomplete.addListener("place_changed", function () {
				const place = autocomplete.getPlace();
				if (!place || !place.geometry || !place.geometry.location) {
					qvResetearEstimacion("Elegí una dirección de la lista de sugerencias.");
					return;
				}
				const lat = place.geometry.location.lat();
				const lng = place.geometry.location.lng();
				const label = qvPreservarAltura(input.value, place.formatted_address || place.name || input.value);
				input.value = label;
				selectedLabel = label;
				const latInput = qvEl(campo.latId);
				const lngInput = qvEl(campo.lngId);
				if (latInput) latInput.value = lat;
				if (lngInput) lngInput.value = lng;
				actualizarGoogle();
			});

			input.addEventListener("input", function () {
				if (selectedLabel && input.value !== selectedLabel) {
					selectedLabel = "";
					const latInput = qvEl(campo.latId);
					const lngInput = qvEl(campo.lngId);
					if (latInput) latInput.value = "";
					if (lngInput) lngInput.value = "";
					qvResetearEstimacion("Elegí una dirección de la lista de sugerencias.");
				}
			});
		});
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", qvIniciar);
	} else {
		qvIniciar();
	}
})();
