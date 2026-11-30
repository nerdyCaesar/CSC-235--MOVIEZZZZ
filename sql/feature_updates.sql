UPDATE users
SET role_id = (
    SELECT role_id
    FROM roles
    WHERE role_type = 'admin'
)
WHERE user_id = 1;
