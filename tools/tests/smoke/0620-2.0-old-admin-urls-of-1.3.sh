echo "== 2.0: the old admin URLs of 1.3"
# 4.0 (FRONT-4): the per-page Modal of 1.x and its 2.0 conversion are gone – every 3.x database ran it
check "2.0: old admin URLs of 1.3 lead to the start screen, not a redirect" 200 "/admin.php?modul=stranky&akce=novy" "Přehled"
