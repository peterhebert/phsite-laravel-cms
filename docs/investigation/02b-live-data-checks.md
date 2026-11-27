-- 1. Check active polymorphic scopes in phsite_c_titles
```sql
SELECT 'phsite_c_titles' AS table_name, scope, COUNT(*) AS row_count 
FROM phsite_c_titles 
GROUP BY scope;
```
returns:
+-----------------+---------+-----------+
| table_name      | scope   | row_count |
+-----------------+---------+-----------+
| phsite_c_titles | content |         8 |
| phsite_c_titles | site    |         1 |
+-----------------+---------+-----------+

-- 2. Check active polymorphic scopes in phsite_c_metadata
```sql
SELECT 'phsite_c_metadata' AS table_name, scope, COUNT(*) AS row_count 
FROM phsite_c_metadata 
GROUP BY scope;
```
returns:
-------------------+---------+-----------+
| table_name        | scope   | row_count |
+-------------------+---------+-----------+
| phsite_c_metadata | content |        16 |
| phsite_c_metadata | site    |         1 |
+-------------------+---------+-----------+


-- 3. Check for duplicate usernames

```sql
SELECT username, COUNT(*) AS duplicate_count 
FROM phsite_s_users 
GROUP BY username 
HAVING COUNT(*) > 1;
```
returns: empty set (0 rows)


-- 4. Check for double-encoded UTF-8 (mojibake)
```sql
SELECT title_id, title 
FROM phsite_c_titles 
WHERE title LIKE '%Ã%' 
LIMIT 15;
```
returns:
+----------+-----------------------------------------+
| title_id | title                                   |
+----------+-----------------------------------------+
|        1 | phSite CMS                              |
|        2 | Development                             |
|        3 | phSIte CMS                              |
|        4 | Features                                |
|        5 | Installation                            |
|        6 | Resources                               |
|        7 | Screencasts                             |
|        8 | File Structure                          |
|        9 | Virtual machine development environment |
+----------+-----------------------------------------+

-- 5. Check for legacy 0000-00-00 dates
```sql
SELECT COUNT(*) AS zero_expiry_dates 
FROM phsite_c_content 
WHERE CAST(date_end_expiry AS CHAR) LIKE '0000%';
```
returns:
+-------------------+
| zero_expiry_dates |
+-------------------+
|                 0 |
+-------------------+
