'use client'
import { useEffect, useState } from 'react'
import { useRouter } from 'next/navigation'
import DashboardLayout from '@/components/layout/DashboardLayout'
import { useAuth } from '@/hooks/useAuth'
import { apiClient } from '@/lib/api/client'
import { toast } from 'react-hot-toast'
export default function InstagramSettingsPage(){
 const {user,loading,isAuthenticated}=useAuth(); const router=useRouter(); const [form,setForm]=useState({instagram_user_id:'',access_token:'',username:'',enabled:false,max_posts:6,api_version:'v21.0'}); const [busy,setBusy]=useState(false)
 useEffect(()=>{if(!loading&&!isAuthenticated)router.push('/login'); if(isAuthenticated&&['administrator','root'].includes(user?.level||''))apiClient.get('/instagram/settings').then(r=>setForm(f=>({...f,...r.data,access_token:''}))).catch(()=>toast.error('Gagal mengambil pengaturan Instagram'))},[loading,isAuthenticated,user,router])
 const change=(e:any)=>setForm({...form,[e.target.name]:e.target.type==='checkbox'?e.target.checked:e.target.type==='number'?Number(e.target.value):e.target.value})
 const save=async(e:any)=>{e.preventDefault();setBusy(true);try{await apiClient.put('/instagram/settings',form);toast.success('Pengaturan Instagram berhasil disimpan')}catch(e:any){toast.error(e.response?.data?.message||'Gagal menyimpan pengaturan')}finally{setBusy(false)}}
 const sync=async()=>{setBusy(true);try{const r=await apiClient.post('/instagram/sync');toast.success(r.data.message)}catch(e:any){toast.error(e.response?.data?.message||'Sinkronisasi gagal')}finally{setBusy(false)}}
 if(loading||!isAuthenticated)return null; return <DashboardLayout><div className="max-w-2xl p-6"><h1 className="text-2xl font-bold mb-6">Pengaturan Instagram</h1><form onSubmit={save} className="space-y-4">{[['instagram_user_id','Instagram User ID'],['access_token','Access Token (kosongkan jika tidak berubah)'],['username','Nama pengguna'],['api_version','Versi API Graph']].map(([name,label])=><label key={name} className="block"><span className="block text-sm font-medium mb-1">{label}</span><input name={name} type={name==='access_token'?'password':'text'} value={(form as any)[name]} onChange={change} className="w-full rounded border p-2" /></label>)}<label className="block"><span className="block text-sm font-medium mb-1">Maksimal postingan</span><input name="max_posts" type="number" min="1" max="25" value={form.max_posts} onChange={change} className="rounded border p-2" /></label><label className="flex gap-2"><input name="enabled" type="checkbox" checked={form.enabled} onChange={change}/> Aktifkan feed Instagram</label><div className="flex gap-3"><button disabled={busy} className="rounded bg-blue-600 px-4 py-2 text-white">Simpan</button><button type="button" disabled={busy} onClick={sync} className="rounded bg-gray-700 px-4 py-2 text-white">Sinkronkan Sekarang</button></div></form></div></DashboardLayout>
}
