{{-- A contact's Smove state: on the list / waiting for Smove to work again ($pending: SmovePendingSync::joiningEmails()) / nothing. --}}
@props(['contact', 'pending'])
@if ($contact->smove_contact_id)<span class="badge badge-success" title="נמצא ברשימת התפוצה ב־Smove (לפי כתובת הדוא״ל)">Smove</span>@elseif ($pending->contains(\App\Models\SmovePendingSync::normalize($contact->email)))<span class="badge badge-warning" title="יתווסף אוטומטית כש־Smove יחזור לפעול">ממתין ל־Smove</span>@endif
