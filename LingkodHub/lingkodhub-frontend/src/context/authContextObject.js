import { createContext } from 'react';

/** The signed-in user and auth actions; provided by AuthProvider, read with useAuth(). */
export const AuthContext = createContext(null);
