@include('masterdata.partners._field', ['name' => 'city', 'label' => 'City', 'col' => 'col-md-4', 'placeholder' => 'e.g. Casablanca', 'attributes' => 'maxlength="100" list="cities"'])
@include('masterdata.partners._field', ['name' => 'postal_code', 'label' => 'Postal code', 'col' => 'col-md-4', 'attributes' => 'maxlength="20"'])
@include('masterdata.partners._field', ['name' => 'country', 'label' => 'Country', 'col' => 'col-md-4', 'default' => 'Morocco', 'attributes' => 'maxlength="100"'])
<datalist id="cities">
    @foreach(['Agadir', 'Al Hoceima', 'Beni Mellal', 'Berrechid', 'Casablanca', 'Dakhla', 'El Jadida', 'Errachidia', 'Essaouira', 'Fès', 'Kénitra', 'Khouribga', 'Laâyoune', 'Larache', 'Marrakech', 'Meknès', 'Mohammedia', 'Nador', 'Ouarzazate', 'Oujda', 'Rabat', 'Safi', 'Salé', 'Settat', 'Tanger', 'Taza', 'Témara', 'Tétouan'] as $city)
        <option value="{{ $city }}"></option>
    @endforeach
</datalist>
