s/AND \(gm\.id IS NULL OR g\.visibility NOT IN \(:members, :own\)\)/AND (:members <> :own)/;
