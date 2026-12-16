import React from 'react';

export default function UserProfile({ user }) {
  if (!user || typeof user !== 'object') return <div>Profile unavailable.</div>;

  return (
    <div className="p-4 bg-green-50 rounded">
      <h3 className="text-lg font-semibold mb-2">Welcome, {user.name || 'user'}!</h3>
      {user.email && <p>Email: {user.email}</p>}
      {user.role && <p>Role: {user.role}</p>}
    </div>
  );
}
