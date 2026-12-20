echo "== 4.1.7: save_redirect refuses what the admin and save_redirects refuse"
S7103_EXT=$(setting_stored extensions); features +presmerovani
mcp save_redirects '{"redirects":[{"from":"/s7103a/*","to":"/s7103b/*"}]}' > /dev/null
s7103_rows() { sq "SELECT CONCAT(z_adresy, '>', na_adresu, ' ', typ) FROM ka_presmerovani WHERE z_adresy LIKE 's7103$1' ORDER BY z_adresy"; }
expect "4.1.7: a loop through a pattern is refused by save_redirects" "$(mcp save_redirects '{"redirects":[{"from":"/s7103b/1","to":"/s7103a/1"}]}' | grep -c 'would make a loop')" "1"
expect "4.1.7: … and by save_redirect" "$(mcp save_redirect '{"from":"/s7103b/1","to":"/s7103a/1"}' | grep -c 'would make a loop')|$(s7103_rows 'b%')" "1|"
expect "4.1.7: a code the tool does not know is refused, not saved as 301" "$(mcp save_redirect '{"from":"/s7103-gone","to":"/","code":410}' | grep -c 'save_redirects')|$(s7103_rows -gone)" "1|"
mcp save_redirect '{"from":"/s7103-x","to":"/kontakt","code":302}' > /dev/null
mcp save_redirect '{"from":"/s7103-stará","to":"/kontakt"}' > /dev/null
expect "4.1.7: a normal redirect is saved with its code, an old path with accents too" "$(s7103_rows '-%' | tr '\n' '|')" "s7103-stará>kontakt 301|s7103-x>kontakt 302|"
sq "DELETE FROM ka_presmerovani WHERE z_adresy LIKE 's7103%'" > /dev/null
features --exact "$S7103_EXT"
