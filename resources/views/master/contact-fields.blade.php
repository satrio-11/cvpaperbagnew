<x-field label="Nomor telepon / WhatsApp" name="phone" :value="$contact?->phone" maxlength="40"/>
<div class="full-width"><x-field label="Alamat" name="address" type="textarea" :value="$contact?->address" maxlength="2000"/></div>
<div class="full-width"><x-field label="Catatan" name="notes" type="textarea" :value="$contact?->notes" maxlength="2000"/></div>
