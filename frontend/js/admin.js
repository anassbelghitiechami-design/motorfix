//Panel del administrador: usuarios y sus roles
//Se carga en admin.html despues de sesion.js

const urlAdmin = "../backend/sw/admin_sw.php";

//textos que se enseñan para cada rol de la BD
const textosRol = {
    admin: "Administrador",
    oficina: "Oficina",
    mecanico: "Mecánico",
    cliente: "Cliente"
};

//textos que se enseñan para cada estado de las citas
const textosEstado = {
    pendiente: "Pendientes",
    confirmada: "Confirmadas",
    rechazada: "Rechazadas",
    en_curso: "En el taller",
    finalizada: "Finalizadas"
};

//Paginador (Sprint 7): la pagina de usuarios que se esta viendo.
//Al cambiar un rol o un precio se vuelve a pedir la misma pagina, no la 1
let paginaUsuarios = 1;

//Filtros (Sprint 7): el rol y el buscador por nombre o email. Al cambiar cualquiera
//se vuelven a pedir los usuarios desde la pagina 1 ("input" salta con cada letra que se escribe)
const filtroRol = document.getElementById("filtroRol");
filtroRol.addEventListener("change", (event) => {
    paginaUsuarios = 1;
    listarUsuarios();
});

const buscarUsuario = document.getElementById("buscarUsuario");
buscarUsuario.addEventListener("input", (event) => {
    paginaUsuarios = 1;
    listarUsuarios();
});

//al abrir la pagina pedimos las metricas y los usuarios
cargarMetricas();
listarUsuarios();


// ---------- Metricas ----------

function cargarMetricas(){
    let request = {};
    request.action = "metricas";

    fetch(urlAdmin, {
        method: "POST",
        body: JSON.stringify(request),
        headers: {
            "Content-Type": "application/json",
        },
    })
    .then(response => response.json())
    .then(response => {
        console.log(response);

        if (response.success) {
            pintarMetricas(response.data);
        } else {
            mostrarMensaje(response.msg, "error");
        }
    })
    .catch(function (error) {
        console.log("Hubo un problema con la peticion fetch:" + error.message);
        mostrarMensaje("No se ha podido conectar con el servidor", "error");
    });
}


function pintarMetricas(metricas){
    const facturacion = metricas.facturacion;

    document.getElementById("facturacionTotal").textContent = formatearEuros(facturacion.total);
    document.getElementById("facturacionDetalle").textContent = facturacion.num_facturas + " facturas · base " +
        formatearEuros(facturacion.base_imponible) + " + IVA " + formatearEuros(facturacion.cuota_iva);

    document.getElementById("totalCitas").textContent = metricas.total_citas;
    document.getElementById("citasDetalle").textContent = metricas.citas.pendiente + " pendientes de validar";
    document.getElementById("totalClientes").textContent = metricas.clientes;
    document.getElementById("totalVehiculos").textContent = metricas.vehiculos;

    //una fila por estado con su numero de citas
    const tabla = document.getElementById("tablaEstados");
    tabla.textContent = "";

    const estados = ["pendiente", "confirmada", "rechazada", "en_curso", "finalizada"];
    for (let i = 0; i < estados.length; i++) {
        const estado = estados[i];
        //cada etiqueta se crea con createElement, se rellena con textContent y se mete con appendChild
        const fila = document.createElement("tr");
        const celdaEstado = crearCelda(fila, "");
        const etiqueta = document.createElement("span");
        etiqueta.className = "estado estado-" + estado;
        etiqueta.textContent = textosEstado[estado];
        celdaEstado.appendChild(etiqueta);
        crearCelda(fila, metricas.citas[estado]);
        tabla.appendChild(fila);
    }
}


//93.4 -> "93,40 €" (toFixed deja 2 decimales y cambiamos el punto por coma)
function formatearEuros(numero){
    return Number(numero).toFixed(2).replace(".", ",") + " €";
}


// ---------- Usuarios ----------

//pide al servidor la pagina paginaUsuarios con lo que haya en los filtros
function listarUsuarios(){
    let request = {};
    request.action = "listarUsuarios";
    request.data = {
        pagina: paginaUsuarios,
        rol: filtroRol.value,
        texto: buscarUsuario.value.trim()
    };

    fetch(urlAdmin, {
        method: "POST",
        body: JSON.stringify(request),
        headers: {
            "Content-Type": "application/json",
        },
    })
    .then(response => response.json())
    .then(response => {
        console.log(response);

        if (response.success) {
            //data trae {filas, total, pagina, porPagina}
            paginaUsuarios = response.data.pagina;
            pintarUsuarios(response.data.filas);
            pintarPaginador("paginadorUsuarios", response.data, (pagina) => {
                paginaUsuarios = pagina;
                listarUsuarios();
            });
        } else {
            mostrarMensaje(response.msg, "error");
        }
    })
    .catch(function (error) {
        console.log("Hubo un problema con la peticion fetch:" + error.message);
        mostrarMensaje("No se ha podido conectar con el servidor", "error");
    });
}


//una fila por usuario. A los del taller se les puede cambiar el rol con un desplegable; a los clientes no
//Como no sabemos cuantos usuarios hay, cada etiqueta se crea con createElement,
//se le pone el dato con textContent (asi no se ejecuta como HTML) y se mete en la pagina con appendChild.
//Son metodos del DOM, igual que getElementById (https://es.wikipedia.org/wiki/Document_Object_Model)
function pintarUsuarios(usuarios){
    const tabla = document.getElementById("tablaUsuarios");
    tabla.textContent = "";

    //con el buscador puede que no salga ninguno: una fila con el aviso que ocupa las 5 columnas
    if (usuarios.length == 0) {
        const fila = document.createElement("tr");
        const celda = crearCelda(fila, "No hay usuarios con esa búsqueda.");
        celda.colSpan = 5;
        celda.className = "detalle";
        tabla.appendChild(fila);
        return;
    }

    for (let i = 0; i < usuarios.length; i++) {
        const usuario = usuarios[i];

        const fila = document.createElement("tr");
        crearCelda(fila, usuario.nombre);
        crearCelda(fila, usuario.email);
        const celdaRol = crearCelda(fila, "");
        const celdaGuardar = crearCelda(fila, "");
        const celdaPrecio = crearCelda(fila, "");

        if (usuario.rol == "cliente") {
            celdaRol.textContent = textosRol[usuario.rol];
        } else {
            //desplegable con los tres roles del taller (value = rol de la BD, texto = como se enseña)
            const select = document.createElement("select");
            select.setAttribute("aria-label", "Rol de " + usuario.nombre);
            const roles = ["admin", "oficina", "mecanico"];
            for (let j = 0; j < roles.length; j++) {
                const opcion = document.createElement("option");
                opcion.value = roles[j];
                opcion.textContent = textosRol[roles[j]];
                select.appendChild(opcion);
            }
            select.value = usuario.rol;
            celdaRol.appendChild(select);

            const boton = crearBoton("Guardar", "boton boton-pequeno");
            boton.addEventListener("click", (event) => {
                cambiarRol(usuario, select.value);
            });
            celdaGuardar.appendChild(boton);
        }

        //solo los mecanicos tienen tarifa: un input con su precio y un boton para guardarlo
        if (usuario.rol == "mecanico") {
            const inputPrecio = document.createElement("input");
            inputPrecio.type = "number";
            inputPrecio.min = "0";
            inputPrecio.step = "0.01";
            inputPrecio.className = "input-precio";
            inputPrecio.value = usuario.precio_hora;
            inputPrecio.setAttribute("aria-label", "Precio por hora de " + usuario.nombre);
            celdaPrecio.appendChild(inputPrecio);

            const botonPrecio = crearBoton("Guardar precio", "boton boton-pequeno");
            botonPrecio.addEventListener("click", (event) => {
                cambiarPrecioHora(usuario, inputPrecio.value);
            });
            celdaPrecio.appendChild(botonPrecio);
        } else {
            celdaPrecio.textContent = "—";
        }

        tabla.appendChild(fila);
    }
}


function cambiarRol(usuario, nuevoRol){
    if (nuevoRol == usuario.rol) {
        mostrarMensaje(usuario.nombre + " ya tiene ese rol", "error");
        return;
    }

    let seguro = confirm("¿Cambiar el rol de " + usuario.nombre + " a " + textosRol[nuevoRol] + "?");
    if (!seguro) {
        return;
    }

    let request = {};
    request.action = "cambiarRol";
    request.data = { id_usuario: usuario.id_usuario, rol: nuevoRol };

    fetch(urlAdmin, {
        method: "POST",
        body: JSON.stringify(request),
        headers: {
            "Content-Type": "application/json",
        },
    })
    .then(response => response.json())
    .then(response => {
        console.log(response);

        if (response.success) {
            mostrarMensaje(response.msg, "exito");
        } else {
            mostrarMensaje(response.msg, "error");
        }
        listarUsuarios(); //si ha fallado, el desplegable vuelve a su rol de verdad
    })
    .catch(function (error) {
        console.log("Hubo un problema con la peticion fetch:" + error.message);
        mostrarMensaje("No se ha podido conectar con el servidor", "error");
    });
}


//cambia la tarifa por hora de un mecanico. Las reparaciones ya guardadas se quedan con su precio
function cambiarPrecioHora(usuario, nuevoPrecio){
    if (nuevoPrecio == "") {
        mostrarMensaje("Escribe el precio por hora de " + usuario.nombre, "error");
        return;
    }

    let request = {};
    request.action = "cambiarPrecioHora";
    request.data = { id_usuario: usuario.id_usuario, precio_hora: nuevoPrecio };

    fetch(urlAdmin, {
        method: "POST",
        body: JSON.stringify(request),
        headers: {
            "Content-Type": "application/json",
        },
    })
    .then(response => response.json())
    .then(response => {
        console.log(response);

        if (response.success) {
            mostrarMensaje(response.msg, "exito");
        } else {
            mostrarMensaje(response.msg, "error");
        }
        listarUsuarios(); //si ha fallado, el input vuelve al precio de verdad
    })
    .catch(function (error) {
        console.log("Hubo un problema con la peticion fetch:" + error.message);
        mostrarMensaje("No se ha podido conectar con el servidor", "error");
    });
}


// ---------- Paginador (Sprint 7) ----------

//pinta debajo de la tabla el texto "Mostrando 11–19 de 19" y los botones « Anterior · 1 2 · Siguiente »
//Es la misma funcion que en oficina.js (cada panel tiene sus funciones, como crearCelda)
//idDiv: el div donde va. datos: lo que devuelve el servidor {filas, total, pagina, porPagina}
//irAPagina: la funcion que se llama al pulsar un boton, con el numero de pagina
function pintarPaginador(idDiv, datos, irAPagina){
    const paginador = document.getElementById(idDiv);
    paginador.textContent = "";

    //Math.ceil redondea hacia arriba: 19 / 10 = 1,9 -> 2 paginas
    const totalPaginas = Math.ceil(datos.total / datos.porPagina);

    //el texto de la izquierda
    const texto = document.createElement("p");
    texto.className = "paginador-texto";
    if (datos.total == 0) {
        texto.textContent = "No hay resultados";
    } else {
        const primera = (datos.pagina - 1) * datos.porPagina + 1;
        //Math.min se queda con el mas pequeño: en la ultima pagina puede haber menos de 10
        const ultima = Math.min(datos.pagina * datos.porPagina, datos.total);
        texto.textContent = "Mostrando " + primera + "–" + ultima + " de " + datos.total;
    }
    paginador.appendChild(texto);

    //si todo cabe en una pagina no hacen falta botones
    if (totalPaginas <= 1) {
        return;
    }

    const botones = document.createElement("div");
    botones.className = "paginador-botones";

    //Anterior: desactivado en la primera pagina
    const anterior = crearBoton("« Anterior", "boton boton-secundario boton-pequeno");
    anterior.disabled = datos.pagina == 1;
    anterior.addEventListener("click", (event) => {
        irAPagina(datos.pagina - 1);
    });
    botones.appendChild(anterior);

    //un boton por pagina; el de la pagina actual va relleno de rojo
    for (let i = 1; i <= totalPaginas; i++) {
        const boton = crearBoton(i, "boton boton-pequeno");
        if (i == datos.pagina) {
            boton.setAttribute("aria-current", "page");
        } else {
            boton.className = "boton boton-secundario boton-pequeno";
        }
        boton.addEventListener("click", (event) => {
            irAPagina(i);
        });
        botones.appendChild(boton);
    }

    //Siguiente: desactivado en la ultima pagina
    const siguiente = crearBoton("Siguiente »", "boton boton-secundario boton-pequeno");
    siguiente.disabled = datos.pagina == totalPaginas;
    siguiente.addEventListener("click", (event) => {
        irAPagina(datos.pagina + 1);
    });
    botones.appendChild(siguiente);

    paginador.appendChild(botones);
}


// ---------- Funciones para crear etiquetas ----------
//Se usan en todas las tablas: createElement crea la etiqueta, textContent le pone el texto
//y appendChild la mete dentro de otra (https://es.wikipedia.org/wiki/Document_Object_Model)

//crea una celda <td> con el texto, la mete en la fila y la devuelve (por si hay que meterle algo mas)
function crearCelda(fila, texto){
    const celda = document.createElement("td");
    celda.textContent = texto;
    fila.appendChild(celda);
    return celda;
}


//crea un <button type="button"> con su texto y sus clases
function crearBoton(texto, clases){
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = clases;
    boton.textContent = texto;
    return boton;
}


//enseña el msg del servidor en el div de mensaje (en vez de un alert). tipo puede ser "error" o "exito"
function mostrarMensaje(texto, tipo){
    const mensaje = document.getElementById("mensaje");
    mensaje.textContent = texto;
    mensaje.classList.remove("oculto", "mensaje-error", "mensaje-exito");
    mensaje.classList.add("mensaje-" + tipo);
}
