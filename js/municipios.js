// municipios.js
document.addEventListener("DOMContentLoaded", function () {
    const selectMunicipio = document.getElementById("nuevoMunicipio");
    if (selectMunicipio) {
        selectMunicipio.innerHTML += `<option value="05001">Medellín</option>
<option value="11001">Bogotá D.C.</option>
<option value="76001">Cali</option>
<option value="13001">Cartagena</option>
<option value="08001">Barranquilla</option>
<option value="20001">Valledupar</option>
<option value="17001">Manizales</option>
<option value="15001">Tunja</option>
<option value="18001">Florencia</option>
<option value="23001">Montería</option>
<option value="27001">Quibdó</option>
<option value="50001">Villavicencio</option>
<option value="66001">Pereira</option>
<option value="68001">Bucaramanga</option>
<option value="73001">Ibagué</option>
<option value="81001">Arauca</option>
<option value="86001">Mocoa</option>
<option value="88001">San Andrés</option>`;
    }
});
